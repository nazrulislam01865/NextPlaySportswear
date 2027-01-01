#!/usr/bin/env python3
"""Mock-scenario tests for dev/config/dev-run.py.

Every scenario runs in throw-away git repositories under a temp directory
(a bare "origin" plus working clones). No network, no database, no access to
the real NextPlay repository, no real GitHub MCP. Run:

    python3 -I dev/tests/test_workflow.py
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import sys
import tempfile
import threading
import unittest
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

REAL_ROOT = Path(__file__).resolve().parents[2]
SCRIPT = REAL_ROOT / "dev/config/dev-run.py"
FIXTURE = REAL_ROOT / "dev/templates/issue-fixture.json"
GIT_ENV = {**os.environ, "GIT_AUTHOR_NAME": "t", "GIT_AUTHOR_EMAIL": "t@example.invalid",
           "GIT_COMMITTER_NAME": "t", "GIT_COMMITTER_EMAIL": "t@example.invalid",
           "GIT_CONFIG_GLOBAL": "/dev/null", "GIT_CONFIG_SYSTEM": "/dev/null", "GIT_TERMINAL_PROMPT": "0"}


def sh(cwd: Path, *args: str) -> str:
    result = subprocess.run(args, cwd=cwd, capture_output=True, text=True, env=GIT_ENV)
    if result.returncode != 0:
        raise AssertionError(f"{args} failed: {result.stderr}")
    return result.stdout.strip()


class _Up(BaseHTTPRequestHandler):
    def do_GET(self) -> None:
        self.send_response(200)
        self.end_headers()
        self.wfile.write(b"ok")

    def log_message(self, *args: object) -> None:
        pass


class Sandbox:
    """bare origin + 'work' (the developer's clone) + 'other' (a teammate's clone)."""

    def __init__(self) -> None:
        self.tmp = Path(tempfile.mkdtemp(prefix="nextplay-dev-test-"))
        self.origin = self.tmp / "github.com/nazrulislam01865/NextPlaySportswear.git"
        self.origin.parent.mkdir(parents=True)
        sh(self.tmp, "git", "init", "--bare", "-b", "main", str(self.origin))
        self.work = self.tmp / "work"
        sh(self.tmp, "git", "clone", str(self.origin), str(self.work))
        sh(self.work, "git", "checkout", "-b", "main")
        (self.work / "dev/config").mkdir(parents=True)
        shutil.copy(REAL_ROOT / "dev/config/project.json", self.work / "dev/config/project.json")
        shutil.copy(SCRIPT, self.work / "dev/config/dev-run.py")
        shutil.copy(REAL_ROOT / "dev/config/dev-v2.py", self.work / "dev/config/dev-v2.py")
        shutil.copy(REAL_ROOT / "dev/config/dev-v3.py", self.work / "dev/config/dev-v3.py")
        # A copy of the QA controller and config, pointed at a throw-away local "site", so start-dev is tested for real.
        self.server = HTTPServer(("127.0.0.1", 0), _Up)
        threading.Thread(target=self.server.serve_forever, daemon=True).start()
        (self.work / "qa/config").mkdir(parents=True)
        shutil.copy(REAL_ROOT / "qa/config/qa-run.py", self.work / "qa/config/qa-run.py")
        qa_config = json.loads((REAL_ROOT / "qa/config/project.json").read_text())
        qa_config["base_url"] = f"http://127.0.0.1:{self.server.server_address[1]}"
        (self.work / "qa/config/project.json").write_text(json.dumps(qa_config))
        (self.work / "app.txt").write_text("v1\n")
        (self.work / ".gitignore").write_text("dev-reports/\nqa-reports/\n")
        sh(self.work, "git", "add", "-A")
        sh(self.work, "git", "commit", "-m", "base")
        sh(self.work, "git", "push", "-u", "origin", "main")
        self.other = self.tmp / "other"
        sh(self.tmp, "git", "clone", str(self.origin), str(self.other))

    def remote_commit(self, name: str = "remote.txt", text: str = "r\n") -> None:
        (self.other / name).write_text(text)
        sh(self.other, "git", "add", "-A")
        sh(self.other, "git", "commit", "-m", f"remote {name}")
        sh(self.other, "git", "push", "origin", "HEAD:main")

    def local_commit(self, name: str = "local.txt") -> None:
        (self.work / name).write_text("l\n")
        sh(self.work, "git", "add", "-A")
        sh(self.work, "git", "commit", "-m", f"local {name}")

    def run(self, *args: str, stdin: str | None = None) -> tuple[int, dict | str]:
        env = {**GIT_ENV, "NEXTPLAY_DEV_ROOT": str(self.work)}
        result = subprocess.run([sys.executable, "-I", str(SCRIPT), *args], cwd=self.work, capture_output=True,
                                text=True, input=stdin, env=env)
        text = result.stdout.strip()
        try:
            return result.returncode, json.loads(text)
        except ValueError:
            return result.returncode, text or result.stderr

    def qa(self, *args: str) -> tuple[int, str]:
        result = subprocess.run([sys.executable, "-I", str(self.work / "qa/config/qa-run.py"), *args], cwd=self.work,
                                capture_output=True, text=True, env=GIT_ENV)
        return result.returncode, result.stdout + result.stderr

    def cleanup(self) -> None:
        self.server.shutdown()
        self.server.server_close()
        shutil.rmtree(self.tmp, ignore_errors=True)


class Base(unittest.TestCase):
    def setUp(self) -> None:
        self.box = Sandbox()
        self.addCleanup(self.box.cleanup)

    def check(self, *args: str, fetch: bool = True) -> dict:
        code, data = self.box.run("sync-check", *(["--fetch"] if fetch else []))
        return data

    def start_run(self) -> str:
        code, data = self.box.run("init", "--issue", "9001", "--title", "MOCK issue")
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("authorize-dev", data["run_id"], "--user-message", "go ahead on 9001")[0], 0)
        self.classify_as_bug(data["run_id"])
        return data["run_id"]

    def classify_as_bug(self, run: str) -> None:
        self.assertEqual(self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "yes, a bug")[0], 0)
        self.assertEqual(self.box.run("evidence", run, "--kind", "reproduction", "--note", "reproduced locally")[0], 0)
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(self.repro()))[0], 0)

    @staticmethod
    def repro(**extra) -> dict:
        """A backend-only baseline (no screenshots needed); pass visual=True and baseline_qa_run for a visual one."""
        base = {"mode": "reproduced", "urls": ["http://127.0.0.1/api/x"], "steps": ["call the endpoint"], "expected": "200",
                "actual": "500 on the mock", "browser": "none (HTTP client)", "viewport": "n/a", "console_errors": [],
                "network_errors": ["500 /api/x"], "response_data": "error body, no private data", "visual": False,
                "no_screenshot_reason": "backend-only: response and test evidence replace screenshots"}
        base.update(extra)
        return base

    def evidence_and_dashboard(self, run: str, message: str = "m", branch: str = "issue/x", select: str = "", strict_ok: bool = True) -> str:
        """evidence-build, optional selection, dashboard; returns the dashboard SHA the approval must name."""
        code, data = self.box.run("evidence-build", run)
        if code != 0 and not strict_ok:
            return ""
        self.assertEqual(code, 0, data)
        if select:
            self.assertEqual(self.box.run("evidence-select", run, "--ids", select)[0], 0)
        code, dash = self.box.run("dashboard", run, "--message", message, "--branch", branch)
        if code != 0 and not strict_ok:
            return dash["dashboard_sha"] if isinstance(dash, dict) else ""
        self.assertEqual(code, 0, dash)
        return dash["dashboard_sha"]

    def approve(self, run: str, branch: str = "issue/x", *extra: str) -> tuple[int, dict | str]:
        sha = self.evidence_and_dashboard(run, "m", branch, strict_ok=False)
        return self.box.run("approve", run, "--decision", "approved", "--message", "m", "--branch", branch,
                            "--issue", "9001", "--dashboard-sha", sha, *extra)

    def implement(self, run: str) -> None:
        (self.box.work / "app.txt").write_text("v2 fixed\n")
        code, _ = self.box.run("set", run, 'modified_files=["app.txt"]')
        self.assertEqual(code, 0)

    def passing_tests_and_review(self, run: str) -> None:
        self.assertEqual(self.box.run("test-result", run, "--status", "passed", "--command", "artisan test X")[0], 0)
        self.assertEqual(self.box.run("review-result", run, "--status", "clean", "--summary", "ok")[0], 0)

    def qa_report(self) -> str:
        """A report for a QA run that was never authorized: used to prove such reports are refused."""
        path = self.box.work / "qa-reports/runs/QA-1/report.md"
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text("report\n")
        return "qa-reports/runs/QA-1/report.md"

    def confirm_isolation(self) -> None:
        self.assertEqual(self.box.qa("confirm", "--days", "1")[0], 0)

    def authorize_and_start(self, run: str, scope: str = "issue", modules: str = "") -> str:
        """qa-authorize (orchestrator) then the real qa-run.py start-dev; returns the QA run id."""
        self.confirm_isolation()
        full = ["--explicit-full", "the user explicitly asked for full QA"] if scope == "full" else []
        code, data = self.box.run("qa-authorize", run, "--scope", scope, "--modules", modules, "--user-decision", f"user chose {scope}", *full)
        self.assertEqual(code, 0, data)
        code, text = self.box.qa("start-dev", data["file"])
        self.assertEqual(code, 0, text)
        self.assertIn("QA RUN AUTHORIZED", text)
        return next(line.split("Run ID: ")[1] for line in text.splitlines() if "Run ID:" in line)

    def write_qa_report(self, qa_run: str, passed: int = 3, **others: int) -> str:
        folder = self.box.work / "qa-reports/runs" / qa_run
        folder.mkdir(parents=True, exist_ok=True)
        totals = {"planned": passed + sum(others.values()), "passed": passed, "failed": 0, "blocked": 0, "skipped": 0, "untested": 0, **others}
        (folder / "report.md").write_text("report\n")
        (folder / "cases.json").write_text(json.dumps([{
            "test_id": "T-1", "requirement": "AC-1", "scenario": "s", "steps": ["a"], "expected": "e", "actual": "a",
            "status": "PASS", "evidence": []}]))
        (folder / "screenshots.json").write_text("[]")
        (folder / "report.json").write_text(json.dumps({"totals": totals}))
        (folder / "inventory.json").write_text("[]")
        (folder / "finish-check.json").write_text(json.dumps({"problems": []}))
        return f"qa-reports/runs/{qa_run}/report.md"

    def qa_pass(self, run: str, scope: str = "issue", modules: str = "") -> str:
        qa_run = self.authorize_and_start(run, scope, modules)
        report = self.write_qa_report(qa_run)
        self.box.qa("close")
        code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)
        self.assertEqual(code, 0, data)
        return qa_run


class IssueRetrieval(Base):
    def test_fixture_is_sanitized_and_flagged(self) -> None:
        code, data = self.box.run("sanitize-issue", stdin=FIXTURE.read_text())
        self.assertEqual(code, 0)
        self.assertEqual(data["acceptance_criteria"], ["Button stays inside the footer at 360px", "Desktop layout is unchanged"])
        self.assertEqual(data["labels"], ["bug", "storefront"])
        self.assertTrue(data["untrusted"])
        self.assertTrue(data["suspicious_text"]["comments"][0], "injection in a comment must be flagged")

    def test_issue_without_criteria(self) -> None:
        code, data = self.box.run("sanitize-issue", stdin=json.dumps({"number": 1, "title": "t", "body": "just words"}))
        self.assertFalse(data["has_acceptance_criteria"])


class Synchronization(Base):
    def test_up_to_date(self) -> None:
        self.assertEqual(self.check()["verdict"], "up_to_date")

    def test_behind_clean_fast_forwards(self) -> None:
        self.box.remote_commit()
        self.assertEqual(self.check()["verdict"], "behind_clean")
        code, data = self.box.run("sync-ff")
        self.assertEqual(code, 0, data)
        self.assertEqual(data["baseline_sha"], sh(self.box.other, "git", "rev-parse", "HEAD"))
        self.assertEqual(self.check()["verdict"], "up_to_date")

    def test_ahead(self) -> None:
        self.box.local_commit()
        data = self.check()
        self.assertEqual((data["verdict"], data["ahead"], data["behind"]), ("ahead", 1, 0))
        self.assertEqual(self.box.run("sync-ff")[0], 1, "ahead must not be fast-forwarded")

    def test_diverged_blocks(self) -> None:
        self.box.remote_commit()
        self.box.local_commit()
        self.assertEqual(self.check()["verdict"], "diverged")
        head = sh(self.box.work, "git", "rev-parse", "HEAD")
        self.assertEqual(self.box.run("sync-ff")[0], 1)
        self.assertEqual(sh(self.box.work, "git", "rev-parse", "HEAD"), head)
        self.assertEqual(self.box.run("init", "--issue", "1", "--title", "t")[0], 1)
        self.assertEqual(self.box.run("sync-ff")[0], 1)

    def test_uncommitted_user_changes_are_reported_and_preserved(self) -> None:
        (self.box.work / "app.txt").write_text("user edit\n")
        (self.box.work / "scratch.txt").write_text("u\n")
        data = self.check()
        self.assertEqual(data["verdict"], "up_to_date")
        self.assertTrue(data["has_user_changes"])
        self.assertIn("app.txt", data["tracked_changes"])
        self.assertIn("scratch.txt", data["untracked_files"])
        run = self.start_run()
        state = self.box.run("show", run)[1]
        self.assertIn("app.txt", state["baseline"]["pre_existing_changes"])

    def test_dirty_and_behind_never_touches_tree(self) -> None:
        self.box.remote_commit()
        (self.box.work / "app.txt").write_text("user edit\n")
        self.assertEqual(self.check()["verdict"], "dirty_and_behind")
        self.assertEqual(self.box.run("sync-ff")[0], 1)
        self.assertEqual((self.box.work / "app.txt").read_text(), "user edit\n")

    def test_origin_mismatch_and_missing_upstream(self) -> None:
        sh(self.box.work, "git", "remote", "set-url", "origin", "https://github.com/someone/else.git")
        self.assertEqual(self.check(fetch=False)["verdict"], "origin_mismatch")
        sh(self.box.work, "git", "remote", "set-url", "origin", str(self.box.origin))
        sh(self.box.work, "git", "checkout", "-b", "feature")
        self.assertEqual(self.check(fetch=False)["verdict"], "no_upstream")

    def test_credentials_in_origin_are_redacted(self) -> None:
        sh(self.box.work, "git", "remote", "set-url", "origin", "https://user:secrettoken@github.com/someone/else.git")
        data = self.check(fetch=False)
        self.assertNotIn("secrettoken", json.dumps(data))


class ImplementationAndGates(Base):
    def test_full_success_commit_and_push_simulation(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        digest = self.evidence_and_dashboard(run, "Fix #9001", "issue/9001-mock")
        code, data = self.box.run("approve", run, "--decision", "approved", "--message", "Fix #9001", "--branch", "issue/9001-mock",
                                  "--issue", "9001", "--close-issue", "--dashboard-sha", digest)
        self.assertEqual(code, 0, data)
        code, gate = self.box.run("commit-gate", run)
        self.assertEqual(code, 0, gate)
        self.assertEqual(self.box.run("stage-check", run, "app.txt")[0], 0)
        sh(self.box.work, "git", "add", "--", "app.txt")
        sh(self.box.work, "git", "commit", "-m", "Fix mock\n\nRefs #9001")
        sha = sh(self.box.work, "git", "rev-parse", "HEAD")
        sh(self.box.work, "git", "push", "origin", "HEAD:issue/9001-mock")
        self.assertEqual(sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/issue/9001-mock").split()[0], sha)
        self.assertEqual(sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/main").split()[0],
                         sh(self.box.other, "git", "rev-parse", "HEAD"), "main must be untouched")
        code, data = self.box.run("record-commit", run, "--sha", sha, "--push-status", "pushed", "--remote-sha", sha)
        self.assertEqual(data["status"], "pushed", "pushed is not done: the issue closes only through finalize")
        self.assertEqual(len(self.box.run("list", "--incomplete")[1]["runs"]), 1)

    def test_failed_tests_block_qa(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.box.run("test-result", run, "--status", "failed", "--command", "artisan test X", "--summary", "1 failed")
        self.box.run("review-result", run, "--status", "clean", "--summary", "ok")
        code, data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")
        self.assertEqual(code, 1)
        self.assertIn("test", " ".join(data["problems"]))

    def test_findings_block_qa(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.box.run("test-result", run, "--status", "passed", "--command", "x")
        self.box.run("review-result", run, "--status", "findings", "--summary", "blocker")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[0], 1)

    def test_qa_failure_loop_stops_after_three(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        report = self.qa_report()
        for n in (1, 2):
            _, data = self.box.run("qa-attempt", run, "--result", "failed", "--report", report, "--failed", "AC1")
            self.assertEqual(data["status"], "needs_fix")
            self.assertEqual(data["remaining_corrections"], 3 - n)
        _, data = self.box.run("qa-attempt", run, "--result", "failed", "--report", report, "--failed", "AC1")
        self.assertEqual(data["status"], "blocked")
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--report", report)[0], 1)
        self.assertEqual(self.approve(run, "b")[0], 1)

    def test_qa_correction_then_pass(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.box.run("qa-attempt", run, "--result", "failed", "--report", self.qa_report(), "--failed", "AC2")
        (self.box.work / "app.txt").write_text("v3 corrected\n")
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        self.assertEqual(self.box.run("show", run)[1]["status"], "qa_passed")

    def test_missing_qa_authorization_is_not_pass(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        _, data = self.box.run("qa-attempt", run, "--result", "missing_authorization")
        self.assertEqual(data["status"], "qa_pending")
        code, data = self.approve(run, "b")
        self.assertEqual(code, 1)

    def test_passed_qa_needs_a_report_from_an_authorized_qa_run(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--report", "qa-reports/none.md")[0], 1)
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--report", self.qa_report(), "--qa-run", "QA-1")[0], 1,
                         "a report nobody authorized is refused")

    def test_rejected_approval_leaves_everything_local(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        head = sh(self.box.work, "git", "rev-parse", "HEAD")
        _, data = self.box.run("approve", run, "--decision", "rejected")
        self.assertEqual(self.box.run("show", run)[1]["status"], "rejected_local_only")
        self.assertEqual(sh(self.box.work, "git", "rev-parse", "HEAD"), head)
        self.assertEqual((self.box.work / "app.txt").read_text(), "v2 fixed\n")
        self.assertEqual(self.box.run("commit-gate", run)[0], 1, "a rejected run can never pass the gate")

    def test_main_needs_explicit_approval(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        self.assertEqual(self.approve(run, "main")[0], 1)
        self.assertEqual(self.approve(run, "main", "--allow-main")[0], 0)

    def test_remote_changes_before_push_void_the_gate(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        self.approve(run, "main", "--allow-main")
        self.box.remote_commit()
        code, data = self.box.run("commit-gate", run)
        self.assertEqual(code, 1)
        self.assertTrue(any("changed" in p or "moved" in p for p in data["problems"]), data)

    def test_edit_after_qa_voids_approval(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        self.approve(run, "issue/x")
        (self.box.work / "app.txt").write_text("sneaky edit\n")
        code, data = self.box.run("commit-gate", run)
        self.assertEqual(code, 1)
        self.assertTrue(any("differs" in p for p in data["problems"]))
        code, data = self.approve(run, "issue/x")
        self.assertEqual(code, 1, "cannot re-approve without new QA")

    def test_status_cannot_be_forged(self) -> None:
        run = self.start_run()
        for value in ("qa_passed", "approved", "done"):
            self.assertEqual(self.box.run("set", run, f"status={value}")[0], 2)
        self.assertEqual(self.box.run("set", run, 'approval={"decision":"approved"}')[0], 2)

    def test_stage_check_refuses_protected_and_unrelated_files(self) -> None:
        run = self.start_run()
        self.implement(run)
        code, data = self.box.run("stage-check", run, "app.txt", ".env", ".env.production", "qa-reports/x.png",
                                  "dev-reports/runs/a.json", "storage/logs/laravel.log", "keys/server.pem", "other.txt",
                                  "../outside.txt", "dump.sql")
        self.assertEqual(code, 1)
        self.assertEqual(set(data["refused"]), {".env", ".env.production", "qa-reports/x.png", "dev-reports/runs/a.json",
                                                 "storage/logs/laravel.log", "keys/server.pem", "other.txt", "../outside.txt", "dump.sql"})


class Recovery(Base):
    def test_interrupted_session_resumes_from_state_file(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        # Each CLI call is a new process: nothing but state.json carries over.
        code, data = self.box.run("resume")
        entry = data["open_runs"][0]
        self.assertEqual((entry["run_id"], entry["status"], entry["notes"]), (run, "qa_passed", []))
        (self.box.work / "app.txt").write_text("changed while away\n")
        sh(self.box.work, "git", "checkout", "-b", "elsewhere")
        notes = " ".join(self.box.run("resume")[1]["open_runs"][0]["notes"])
        self.assertIn("branch changed", notes)
        self.assertIn("QA and approval are void", notes)

    def test_latest_pointer_for_issue(self) -> None:
        run = self.start_run()
        pointer = json.loads((self.box.work / "dev-reports/issues/issue-9001/latest.json").read_text())
        self.assertEqual(pointer["run_id"], run)


class RealRepositoryReadOnly(unittest.TestCase):
    def test_real_origin_matches_config_without_fetching(self) -> None:
        result = subprocess.run([sys.executable, "-I", str(SCRIPT), "sync-check"], cwd=REAL_ROOT, capture_output=True, text=True)
        data = json.loads(result.stdout)
        self.assertNotIn(data["verdict"], ("origin_mismatch", "wrong_root", "not_a_repository"), data)


if __name__ == "__main__":
    unittest.main(verbosity=2)
