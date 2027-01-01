#!/usr/bin/env python3
"""Mock tests for the V2 gates (dev/config/dev-v2.py): baseline, per-criterion QA results, screenshot evidence,
dashboard-bound approval, screenshot upload hand-off, completion comment and lifecycle stages.

Everything runs in throw-away git repositories (see test_workflow.Sandbox). No real GitHub, no database, no network,
no real screenshots: tiny valid PNG files stand in for what website-qa captures. Run:

    python3 -I dev/tests/test_v2.py
"""

from __future__ import annotations

import importlib.util
import json
import struct
import sys
import unittest
import zlib
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("test_lifecycle", HERE / "test_lifecycle.py")
tl = importlib.util.module_from_spec(_spec)
sys.modules["test_lifecycle"] = tl
_spec.loader.exec_module(tl)
tw = tl.tw
sh = tw.sh
UUID = "0f3a9c1e-1b2d-4c5e-8f60-123456789abc"


def png_bytes(seed: str = "") -> bytes:
    def chunk(kind: bytes, data: bytes) -> bytes:
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xFFFFFFFF)
    rows = b"".join(b"\x00" + bytes([40, 90, 160]) * 8 for _ in range(8))
    return (b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 8, 8, 8, 2, 0, 0, 0)) +
            chunk(b"tEXt", b"Comment\x00" + seed.encode()) + chunk(b"IDAT", zlib.compress(rows)) + chunk(b"IEND", b""))


def shot(file: str, phase: str, width: int, test_id: str, **extra) -> dict:
    return {"file": file, "phase": phase, "viewport": {"width": width, "height": 800}, "test_id": test_id,
            "url": "http://127.0.0.1/products", "captured_at": "2026-12-31T10:00:00+00:00",
            "description": f"{phase} state at {width}px", **extra}


def case(test_id: str, requirement: str, status: str = "PASS", evidence: tuple = (), **extra) -> dict:
    return {"test_id": test_id, "requirement": requirement, "scenario": "scenario", "steps": ["open", "check"], "expected": "e",
            "actual": "a", "status": status, "evidence": list(evidence), **extra}


class V2Base(tw.Base):
    def qa_files(self, qa_run: str, cases: list, shots: list, report: bool = True) -> None:
        if report:
            self.write_qa_report(qa_run)
        folder = self.box.work / "qa-reports/runs" / qa_run
        (folder / "cases.json").write_text(json.dumps(cases))
        (folder / "screenshots.json").write_text(json.dumps(shots))
        evidence = self.box.work / "qa-reports/evidence" / qa_run
        evidence.mkdir(parents=True, exist_ok=True)
        for item in shots:
            (evidence / item["file"]).write_bytes(png_bytes(qa_run + item["file"]))

    def new_run(self, criteria: tuple = ("first", "second")) -> str:
        code, data = self.box.run("init", "--issue", "9001", "--title", "MOCK visual")
        self.assertEqual(code, 0, data)
        run = data["run_id"]
        self.assertEqual(self.box.run("authorize-dev", run, "--user-message", "go ahead on 9001")[0], 0)
        self.assertEqual(self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "bug")[0], 0)
        issue = {"number": 9001, "title": "MOCK visual", "labels": [], "acceptance_criteria": list(criteria)}
        self.assertEqual(self.box.run("set", run, f"issue={json.dumps(issue)}")[0], 0)
        return run

    def baseline(self, run: str, shots: list | None = None, record: bool = True, **repro_extra) -> str:
        self.confirm_isolation()
        code, auth = self.box.run("qa-baseline-authorize", run, "--user-decision", "capture the baseline")
        self.assertEqual(code, 0, auth)
        code, text = self.box.qa("start-dev", auth["file"])
        self.assertEqual(code, 0, text)
        qa_run = next(line.split("Run ID: ")[1] for line in text.splitlines() if "Run ID:" in line)
        shots = [shot("base-before.png", "before", 1280, "BASE-1")] if shots is None else shots
        self.qa_files(qa_run, [case("BASE-1", "BASELINE")], shots)
        self.box.qa("close")
        self.assertEqual(self.box.run("baseline-record", run, "--qa-run", qa_run)[0], 0)
        repro = self.repro(visual=True, baseline_qa_run=qa_run, **repro_extra)
        repro.pop("no_screenshot_reason", None)
        code, data = self.box.run("repro-record", run, stdin=json.dumps(repro))
        self.assertEqual(code, 0, data)
        return qa_run

    def verify(self, run: str, cases: list, shots: list, scope: str = "issue") -> tuple[int, dict | str, str]:
        qa_run = self.authorize_and_start(run, scope)
        self.qa_files(qa_run, cases, shots)
        self.box.qa("close")
        code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run,
                                  "--report", f"qa-reports/runs/{qa_run}/report.md")
        return code, data, qa_run

    GOOD_CASES = [case("T-1", "AC-1", evidence=("after-desktop.png",)), case("T-2", "AC-2", evidence=("after-mobile.png",)),
                  case("T-3", "REG-1")]
    GOOD_SHOTS = [shot("after-desktop.png", "after", 1440, "T-1"), shot("after-mobile.png", "after", 390, "T-2"),
                  shot("detail.png", "detail", 1440, "T-3")]

    def ready_visual(self, **repro_extra) -> str:
        run = self.new_run()
        self.baseline(run, **repro_extra)
        self.implement(run)
        self.passing_tests_and_review(run)
        return run

    def passed_visual(self) -> str:
        run = self.ready_visual(responsive=True)
        code, data, _ = self.verify(run, self.GOOD_CASES, self.GOOD_SHOTS)
        self.assertEqual(code, 0, data)
        return run


class Baseline(V2Base):
    def test_baseline_only_before_implementation_and_never_a_verdict(self) -> None:
        run = self.new_run()
        self.baseline(run)
        self.implement(run)
        code, data = self.box.run("qa-baseline-authorize", run, "--user-decision", "late")
        self.assertEqual(code, 1)
        self.assertIn("before implementation", " ".join(data["problems"]))
        # a baseline QA run can never be recorded as a passing verdict
        self.assertEqual(self.box.run("cancel", run, "--reason", "next scenario")[0], 0)
        run2 = self.new_run()
        qa_run = self.baseline(run2)
        self.assertEqual(self.box.run("qa-attempt", run2, "--result", "passed", "--qa-run", qa_run,
                                      "--report", f"qa-reports/runs/{qa_run}/report.md")[0], 1)

    def test_unreproduced_issue_is_not_a_baseline_unless_user_accepts(self) -> None:
        run = self.new_run()
        record = self.repro(mode="not_reproduced", limitation="", no_screenshot_reason="x")
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(record))[0], 1, "a limitation statement is mandatory")
        record["limitation"] = "could not reproduce on this data set"
        code, data = self.box.run("repro-record", run, stdin=json.dumps(record))
        self.assertFalse(data["baseline_valid"])
        self.assertEqual(self.box.run("implement-gate", run)[0], 1, "no fabricated baseline: reproduction evidence is missing")
        self.assertEqual(self.box.run("repro-record", run, "--accepted-by-user", "proceed without it", stdin=json.dumps(record))[0], 0)
        self.assertEqual(self.box.run("implement-gate", run)[0], 0)

    def test_repro_record_needs_the_required_fields_and_no_secrets(self) -> None:
        run = self.new_run()
        bad = self.repro()
        del bad["console_errors"]
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(bad))[0], 1)
        leaky = self.repro(response_data="Authorization: bearer abc123")
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(leaky))[0], 1)
        visual = self.repro(visual=True)
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(visual))[0], 1, "visual baseline needs a QA baseline run")


class QaCaseResults(V2Base):
    def test_successful_targeted_qa_is_recorded_per_criterion(self) -> None:
        run = self.passed_visual()
        state = self.box.run("show", run)[1]
        self.assertEqual(state["status"], "qa_passed")
        self.assertEqual(state["qa"]["attempts"][0]["scope"], "issue")

    def test_successful_full_qa(self) -> None:
        run = self.ready_visual(responsive=True)
        self.assertEqual(self.box.run("qa-plan", run, "--scopes", "full", "--explicit-full", "the user explicitly asked for full QA")[0], 0)
        code, data, _ = self.verify(run, self.GOOD_CASES, self.GOOD_SHOTS, scope="full")
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("show", run)[1]["qa"]["attempts"][0]["scope"], "full")

    def test_failed_acceptance_criterion_is_never_a_pass_and_is_recorded(self) -> None:
        run = self.ready_visual()
        cases = [case("T-1", "AC-1"), case("T-2", "AC-2", status="FAIL")]
        code, data, qa_run = self.verify(run, cases, [])
        self.assertEqual(code, 1)
        self.assertIn("T-2", " ".join(data["problems"]))
        failed = self.box.run("qa-attempt", run, "--result", "failed", "--qa-run", qa_run,
                              "--report", f"qa-reports/runs/{qa_run}/report.md", "--failed", "AC-2")
        self.assertEqual(failed[0], 0)
        attempt = self.box.run("show", run)[1]["qa"]["attempts"][-1]
        self.assertEqual((attempt["result"], attempt["failed_cases"]), ("failed", ["T-2"]))
        self.assertEqual(self.box.run("show", run)[1]["status"], "needs_fix")

    def test_blocked_criterion_prevents_pass(self) -> None:
        run = self.ready_visual()
        code, data, _ = self.verify(run, [case("T-1", "AC-1"), case("T-2", "AC-2", status="BLOCKED")], [])
        self.assertEqual(code, 1)
        self.assertIn("BLOCKED", " ".join(data["problems"]))

    def test_every_acceptance_criterion_needs_its_own_result(self) -> None:
        run = self.ready_visual()
        code, data, _ = self.verify(run, [case("T-1", "AC-1")], [])
        self.assertEqual(code, 1)
        self.assertIn("AC-2 has no recorded test result", " ".join(data["problems"]))

    def test_not_applicable_needs_a_reason_and_pass_needs_valid_fields(self) -> None:
        run = self.ready_visual()
        code, data, _ = self.verify(run, [case("T-1", "AC-1"), case("T-2", "AC-2", status="NOT APPLICABLE")], [])
        self.assertEqual(code, 1)
        self.assertIn("NOT APPLICABLE needs a reason", " ".join(data["problems"]))
        broken = case("T-2", "AC-2")
        broken["status"] = "MAYBE"
        code, data, _ = self.verify(run, [case("T-1", "AC-1"), broken], [])
        self.assertEqual(code, 1)

    def test_qa_without_case_results_cannot_pass(self) -> None:
        run = self.ready_visual()
        qa_run = self.authorize_and_start(run)
        report = self.write_qa_report(qa_run)
        (self.box.work / "qa-reports/runs" / qa_run / "cases.json").unlink()
        self.box.qa("close")
        code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)
        self.assertEqual(code, 1)
        self.assertIn("cases.json", " ".join(data["problems"]))

    def test_missing_qa_authorization_still_stops_everything(self) -> None:
        run = self.ready_visual()
        code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", "QA-never-authorized", "--report", self.qa_report())
        self.assertEqual(code, 1)


class Evidence(V2Base):
    def build(self, run: str) -> tuple[int, dict | str]:
        return self.box.run("evidence-build", run)

    def test_manifest_records_every_required_field_and_hash(self) -> None:
        run = self.passed_visual()
        code, data = self.build(run)
        self.assertEqual(code, 0, data)
        manifest = json.loads((self.box.work / data["manifest"]).read_text())
        self.assertEqual((manifest["issue"], manifest["run_id"]), (9001, run))
        self.assertEqual(manifest["revision"], sh(self.box.work, "git", "rev-parse", "HEAD"))
        self.assertEqual(manifest["working_tree_fingerprint"], self.box.run("show", run)[1]["qa"]["verified_fingerprint"])
        entry = manifest["entries"][0]
        for key in ("id", "qa_run", "phase", "file", "test_id", "url", "viewport", "captured_at", "description", "sha256", "fingerprint"):
            self.assertIn(key, entry)
        self.assertEqual(len(entry["sha256"]), 64)
        self.assertEqual({e["phase"] for e in manifest["entries"]}, {"before", "after", "detail"})
        self.assertEqual(self.box.run("evidence-verify", run)[0], 0)

    def test_missing_before_screenshot_blocks(self) -> None:
        run = self.new_run()
        self.baseline(run, shots=[])
        self.implement(run)
        self.passing_tests_and_review(run)
        self.verify(run, self.GOOD_CASES, self.GOOD_SHOTS)
        code, data = self.build(run)
        self.assertEqual(code, 1)
        self.assertIn("'before' screenshot", " ".join(data["problems"]))

    def test_missing_after_desktop_and_mobile_screenshots_block(self) -> None:
        run = self.ready_visual(responsive=True)
        self.verify(run, [case("T-1", "AC-1", evidence=("m.png",)), case("T-2", "AC-2")], [shot("m.png", "after", 390, "T-1")])
        code, data = self.build(run)
        self.assertEqual(code, 1)
        self.assertIn("'after' desktop", " ".join(data["problems"]))

    def test_missing_mobile_screenshot_blocks_a_responsive_change(self) -> None:
        run = self.ready_visual(responsive=True)
        self.verify(run, [case("T-1", "AC-1", evidence=("d.png",)), case("T-2", "AC-2")], [shot("d.png", "after", 1440, "T-1")])
        code, data = self.build(run)
        self.assertEqual(code, 1)
        self.assertIn("mobile", " ".join(data["problems"]))

    def test_invalid_evidence_is_rejected(self) -> None:
        run = self.ready_visual(responsive=True)
        shots = [dict(s) for s in self.GOOD_SHOTS]
        code, data, qa_run = self.verify(run, self.GOOD_CASES, shots)
        self.assertEqual(code, 0, data)
        folder = self.box.work / "qa-reports/evidence" / qa_run
        shots_file = self.box.work / "qa-reports/runs" / qa_run / "screenshots.json"
        original = shots_file.read_text()
        # not an image
        (folder / "detail.png").write_bytes(b"this is not an image at all, merely text that is long enough to pass a size check....")
        code, data = self.build(run)
        self.assertEqual((code, "unreadable" in " ".join(data["problems"])), (1, True))
        (folder / "detail.png").write_bytes(png_bytes("fixed"))
        # test id that no case recorded
        bad = json.loads(original)
        bad[0]["test_id"] = "T-404"
        shots_file.write_text(json.dumps(bad))
        code, data = self.build(run)
        self.assertEqual((code, "does not match a recorded test case" in " ".join(data["problems"])), (1, True))
        # a private path or token in the description
        bad = json.loads(original)
        bad[0]["description"] = "admin page at /Users/someone/private with token"
        shots_file.write_text(json.dumps(bad))
        self.assertEqual(self.build(run)[0], 1)
        # missing file
        shots_file.write_text(original)
        (folder / "detail.png").unlink()
        self.assertEqual(self.build(run)[0], 1)

    def test_evidence_is_never_overwritten(self) -> None:
        run = self.passed_visual()
        self.assertEqual(self.build(run)[0], 0)
        state = self.box.run("show", run)[1]
        qa_run = state["qa"]["attempts"][0]["qa_run"]
        (self.box.work / "qa-reports/evidence" / qa_run / "after-desktop.png").write_bytes(png_bytes("replaced after the fact"))
        code, data = self.build(run)
        self.assertEqual(code, 1)
        self.assertIn("never overwritten", " ".join(data["problems"]))

    def test_tampered_snapshot_fails_verification(self) -> None:
        run = self.passed_visual()
        code, data = self.build(run)
        root = self.box.work / "dev-reports/runs" / run / "evidence/issue-9001"
        target = next(p for p in root.glob("QA-*/after-desktop.png"))
        target.chmod(0o644)
        target.write_bytes(png_bytes("tampered"))
        code, data = self.box.run("evidence-verify", run)
        self.assertEqual(code, 1)
        self.assertIn("hash differs", " ".join(data["problems"]))

    def test_code_change_after_qa_voids_evidence_and_approval(self) -> None:
        run = self.passed_visual()
        sha = self.evidence_and_dashboard(run, "m", "issue/x", select="E01,E02,E03")
        (self.box.work / "app.txt").write_text("changed after QA\n")
        self.assertEqual(self.box.run("evidence-verify", run)[0], 1)
        self.assertEqual(self.box.run("approve", run, "--decision", "approved", "--message", "m", "--branch", "issue/x",
                                      "--issue", "9001", "--dashboard-sha", sha)[0], 1)

    def test_selection_rules(self) -> None:
        run = self.passed_visual()
        self.build(run)
        manifest = self.box.run("show", run)[1]["evidence_manifest"]
        ids = {e["file"]: e["id"] for e in json.loads((self.box.work / manifest["path"]).read_text())["entries"]}
        self.assertEqual(self.box.run("evidence-select", run, "--ids", ids["detail.png"])[0], 1, "needs before and after")
        self.assertEqual(self.box.run("evidence-select", run, "--ids", f"{ids['base-before.png']},{ids['after-desktop.png']}")[0], 1, "mobile")
        self.assertEqual(self.box.run("evidence-select", run, "--ids", "E99")[0], 1)
        self.assertEqual(self.box.run("evidence-select", run, "--ids", f"{ids['base-before.png']},{ids['after-desktop.png']},{ids['after-mobile.png']}")[0], 0)

    def test_backend_only_work_uses_test_evidence_not_screenshots(self) -> None:
        run = self.start_run()
        self.implement(run)
        self.passing_tests_and_review(run)
        self.qa_pass(run)
        code, data = self.build(run)
        self.assertEqual(code, 0, data)
        self.assertEqual(data["entries"], 0)


class Approval(V2Base):
    def approve_args(self, sha: str, branch: str = "issue/x", message: str = "m") -> tuple:
        return ("approve", self.run_id, "--decision", "approved", "--message", message, "--branch", branch, "--issue", "9001",
                "--dashboard-sha", sha)

    def prepared(self) -> str:
        self.run_id = self.passed_visual()
        return self.evidence_and_dashboard(self.run_id, "m", "issue/x", select="E01,E02,E03")

    def test_approval_requires_the_dashboard_that_was_shown(self) -> None:
        sha = self.prepared()
        self.assertEqual(self.box.run(*self.approve_args(""))[0], 1)
        self.assertEqual(self.box.run(*self.approve_args("0" * 64))[0], 1)
        self.assertEqual(self.box.run(*self.approve_args(sha, branch="other"))[0], 1, "bound to the destination branch")
        self.assertEqual(self.box.run(*self.approve_args(sha, message="different"))[0], 1, "bound to the commit message")
        self.assertEqual(self.box.run("set", self.run_id, 'limitations=["new limitation"]')[0], 0)
        self.assertEqual(self.box.run(*self.approve_args(sha))[0], 1, "the dashboard changed after it was shown")
        fresh = self.box.run("dashboard", self.run_id, "--message", "m", "--branch", "issue/x")[1]["dashboard_sha"]
        self.assertEqual(self.box.run(*self.approve_args(fresh))[0], 0)

    def test_dashboard_lists_everything_the_user_must_see(self) -> None:
        self.prepared()
        code, dash = self.box.run("dashboard", self.run_id, "--message", "m", "--branch", "issue/x")
        self.assertEqual(code, 0)
        data = dash["data"]
        for key in ("issue", "root_cause", "implementation_summary", "modified_files", "tests", "review", "qa", "limitations", "evidence",
                    "git", "proposed_commit_message", "proposed_completion_comment_sha256"):
            self.assertIn(key, data)
        self.assertEqual(len(dash["screenshots"]), 3)
        self.assertTrue(all((self.box.work / p).is_file() for p in dash["screenshots"]))
        self.assertEqual(data["qa"]["case_counts"], {"PASS": 3})
        self.assertTrue(data["qa"]["scope_reason"], "the reason for the chosen QA scope is recorded")

    def test_rejected_approval_keeps_everything_local(self) -> None:
        self.prepared()
        self.assertEqual(self.box.run("approve", self.run_id, "--decision", "rejected")[0], 0)
        self.assertEqual(self.box.run("show", self.run_id)[1]["status"], "rejected_local_only")
        self.assertEqual(self.box.run("commit-gate", self.run_id)[0], 1)

    def test_evidence_changed_after_approval_cancels_it(self) -> None:
        sha = self.prepared()
        self.assertEqual(self.box.run(*self.approve_args(sha))[0], 0)
        self.assertEqual(self.box.run("commit-gate", self.run_id)[0], 0)
        root = self.box.work / "dev-reports/runs" / self.run_id / "evidence/issue-9001"
        target = next(root.glob("QA-*/after-mobile.png"))
        target.chmod(0o644)
        target.write_bytes(png_bytes("swapped"))
        code, gate = self.box.run("commit-gate", self.run_id)
        self.assertEqual(code, 1)
        self.assertIn("evidence", " ".join(gate["problems"]))

    def test_remote_change_after_approval_cancels_it(self) -> None:
        self.prepared()
        sha = self.box.run("dashboard", self.run_id, "--message", "m", "--branch", "main")[1]["dashboard_sha"]
        self.assertEqual(self.box.run(*self.approve_args(sha, branch="main"), "--allow-main")[0], 0)
        self.box.remote_commit()
        code, gate = self.box.run("commit-gate", self.run_id)
        self.assertEqual(code, 1)
        self.assertIn("changed since approval", " ".join(gate["problems"]))

    def test_sensitive_files_are_never_staged(self) -> None:
        self.prepared()
        for name in (".env", ".env.local", "qa-reports/runs/x/report.md", f"dev-reports/runs/{self.run_id}/state.json", "keys/server.pem", "dump.sql"):
            self.assertEqual(self.box.run("stage-check", self.run_id, name)[0], 1, name)
        self.assertEqual(self.box.run("stage-check", self.run_id, "app.txt")[0], 0)


class Publication(V2Base):
    def published(self, selected: str = "E01,E02,E03") -> tuple[str, str]:
        run = self.passed_visual()
        sha = self.evidence_and_dashboard(run, "Fix #9001", "main", select=selected)
        self.run_id = run
        code, data = self.box.run("approve", run, "--decision", "approved", "--message", "Fix #9001", "--branch", "main", "--issue", "9001",
                                  "--allow-main", "--close-issue", "--dashboard-sha", sha)
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("commit-gate", run)[0], 0)
        sh(self.box.work, "git", "add", "--", "app.txt")
        sh(self.box.work, "git", "commit", "-m", "Fix\n\nRefs #9001")
        commit = sh(self.box.work, "git", "rev-parse", "HEAD")
        sh(self.box.work, "git", "push", "origin", "HEAD:main")
        remote = sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/main").split()[0]
        self.assertEqual(self.box.run("record-commit", run, "--sha", commit, "--push-status", "pushed", "--remote-sha", remote)[0], 0)
        return run, commit

    def urls(self, ids=("E01", "E02", "E03")) -> list[str]:
        return [f"{i}=https://github.com/user-attachments/assets/{UUID[:-1]}{n}" for n, i in enumerate(ids)]

    def draft(self, run: str) -> str:
        code, data = self.box.run("comment-draft", run)
        self.assertEqual(code, 0, data)
        return data["comment"]

    def test_screenshot_upload_failure_keeps_the_issue_open_and_is_resumable(self) -> None:
        run, commit = self.published()
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(code, 0, gate)
        self.assertIn("EVIDENCE_UPLOAD_PENDING", gate["next"])
        code, bundle = self.box.run("upload-bundle", run)
        self.assertEqual((code, bundle["status"]), (0, "EVIDENCE_UPLOAD_PENDING"))
        self.assertEqual(len(list((self.box.work / bundle["bundle_folder"]).glob("*.png"))), 3)
        self.assertEqual(self.box.run("upload-fail", run, "--reason", "GitHub upload failed")[0], 0)
        # nothing can be commented, recorded or closed while attachments are pending
        self.assertEqual(self.box.run("comment-check", run, stdin=self.draft(run))[0], 1)
        self.assertEqual(self.box.run("completion-record", run, "--comment-url", "https://example.invalid/c/1")[0], 1)
        self.assertEqual(self.box.run("issue-status", "plan", run, "--to", "Done", "--observed", "In review")[0], 1)
        # interrupted session: the state shows exactly what is pending
        notes = self.box.run("resume")[1]["open_runs"][0]["notes"]
        self.assertTrue(any("EVIDENCE_UPLOAD_PENDING" in n for n in notes))

    def test_invalid_attachment_urls_are_refused(self) -> None:
        run, _ = self.published()
        for bad in ("E01=file:///Users/me/shot.png", "E01=https://example.com/a.png", "E01=https://github.com/user-attachments/assets/not-a-uuid",
                    "E77=https://github.com/user-attachments/assets/" + UUID):
            self.assertEqual(self.box.run("upload-record", run, "--map", bad)[0], 1, bad)
        code, data = self.box.run("upload-record", run, "--map", *self.urls()[:2])
        self.assertEqual((code, data["status"], data["missing"]), (0, "EVIDENCE_UPLOAD_PENDING", ["E03"]))
        self.assertEqual(self.box.run("comment-check", run, stdin="x")[0], 1)

    def test_completion_comment_must_embed_the_verified_images_and_required_facts(self) -> None:
        run, commit = self.published()
        self.assertEqual(self.box.run("upload-record", run, "--map", *self.urls())[1]["status"], "complete")
        good = self.draft(run)
        self.assertNotIn("{{IMG", good)
        self.assertIn("![before: base-before.png](https://github.com/user-attachments/assets/", good)
        self.assertIn(commit, good)
        qa_run = self.box.run("show", run)[1]["qa"]["attempts"][0]["qa_run"]
        self.assertIn(qa_run, good)
        for name, text in (("local file image", good + "\n![x](file:///Users/me/a.png)"), ("foreign image", good + "\n![x](https://evil.example/a.png)"),
                           ("local path", good + "\nsee dev-reports/runs/x"), ("missing image", good.replace("![", "[")),
                           ("no QA run", good.replace(qa_run, "QA-removed")), ("no marker", good.replace("<!-- nextplay", "<!-- other"))):
            self.assertEqual(self.box.run("comment-check", run, stdin=text)[0], 1, name)
        self.assertEqual(self.box.run("comment-check", run, stdin=good)[0], 0)

    def test_full_publication_closes_only_after_every_gate(self) -> None:
        run, commit = self.published()
        self.assertEqual(self.box.run("upload-record", run, "--map", *self.urls())[0], 0)
        good = self.draft(run)
        self.assertEqual(self.box.run("completion-record", run, "--comment-url", "https://github.com/x/y/issues/9001#issuecomment-11")[0], 1,
                         "an unchecked comment is never recorded")
        self.assertEqual(self.box.run("comment-check", run, stdin=good)[0], 0)
        code, data = self.box.run("completion-record", run, "--comment-url", "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001#issuecomment-4242")
        self.assertEqual(code, 0, data)
        state = self.box.run("show", run)[1]
        self.assertEqual((state["completion"]["comment_id"], state["completion"]["qa_run"]), ("4242", state["qa"]["attempts"][0]["qa_run"]))
        # duplicate prevention: neither check nor the manual path accepts a second comment
        self.assertEqual(self.box.run("comment-check", run, stdin=good)[0], 1)
        self.assertEqual(self.box.run("comment-verify", run, "--comment-url", "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001#issuecomment-1",
                                      stdin=good)[0], 1)
        self.assertEqual(self.box.run("issue-status", "plan", run, "--to", "Done", "--observed", "In review")[0], 0)
        self.assertEqual(self.box.run("issue-status", "record", run, "--to", "Done", "--verified", "Done", "--state", "open")[0], 1,
                         "closure failure: Done must read back closed")
        self.assertEqual(self.box.run("finalize-record", run)[0], 1)
        self.assertEqual(self.box.run("issue-status", "record", run, "--to", "Done", "--verified", "Done", "--state", "closed")[0], 0)
        self.assertEqual(self.box.run("finalize-record", run)[0], 0)

    def test_comment_posted_manually_by_the_user_is_verified_not_repeated(self) -> None:
        run, commit = self.published()
        self.box.run("upload-record", run, "--map", *self.urls())
        good = self.draft(run)
        for url in ("https://github.com/nazrulislam01865/NextPlaySportswear/issues/9002#issuecomment-5", "https://example.com/x#issuecomment-5",
                    "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001"):
            self.assertEqual(self.box.run("comment-verify", run, "--comment-url", url, stdin=good)[0], 1, url)
        self.assertEqual(self.box.run("comment-verify", run, "--comment-url", "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001#issuecomment-5",
                                      stdin=good.replace("![", "["))[0], 1, "the manual comment must contain the images")
        code, data = self.box.run("comment-verify", run, "--comment-url", "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001#issuecomment-5", stdin=good)
        self.assertEqual((code, data["comment_id"]), (0, "5"))
        gate = self.box.run("finalize-check", run)[1]
        self.assertEqual(gate["next"], "issue-status plan --to Done", "finalize resumes after the comment without reposting")

    def test_failure_to_post_the_comment_leaves_the_issue_open(self) -> None:
        run, _ = self.published()
        self.box.run("upload-record", run, "--map", *self.urls())
        self.assertEqual(self.box.run("issue-status", "plan", run, "--to", "Done", "--observed", "In review")[0], 1, "no comment, no Done")
        self.assertEqual(self.box.run("show", run)[1]["status"], "pushed")


class Lifecycle(V2Base):
    def stage(self, run: str, action: str, stage: str, *extra: str) -> tuple[int, dict | str]:
        return self.box.run("lifecycle", action, run, "--stage", stage, *extra)

    def test_logical_stages_map_to_supported_github_statuses(self) -> None:
        run = self.ready_visual()
        code, data = self.stage(run, "plan", "QA Failed")
        self.assertEqual(code, 1, "no failed QA attempt exists")
        self.assertEqual(self.stage(run, "plan", "Done")[0], 1, "Done is set only by finalize")
        self.assertEqual(self.stage(run, "plan", "Ready for Approval")[0], 1)
        code, data, qa_run = self.verify(run, [case("T-1", "AC-1"), case("T-2", "AC-2", status="FAIL")], [])
        self.box.run("qa-attempt", run, "--result", "failed", "--qa-run", qa_run, "--report", f"qa-reports/runs/{qa_run}/report.md")
        code, data = self.stage(run, "plan", "QA Failed", "--note", "AC-2 failed")
        self.assertEqual((code, data["github_status"]), (0, "In progress"))
        self.assertIn("nextplay-dev-progress", data["comment"])
        self.assertEqual(self.stage(run, "record", "QA Failed", "--comment-url", "https://example.invalid/c/2")[0], 0)
        self.assertEqual(self.stage(run, "plan", "QA Failed")[0], 1, "duplicate progress comment prevented")
        self.assertEqual(self.stage(run, "plan", "Nonsense")[0], 1)
        self.assertEqual(self.stage(run, "plan", "In Review")[1]["github_status"], "In review")

    def test_progress_comment_must_not_leak(self) -> None:
        run = self.ready_visual()
        self.assertEqual(self.stage(run, "plan", "In Review", "--note", "see /Users/me/secret")[0], 1)


class Guards(V2Base):
    def test_workflow_files_and_skills(self) -> None:
        root = tw.REAL_ROOT
        skills = {p.parent.name for p in (root / ".claude/skills").glob("nextplay-dev*/SKILL.md")}
        for name in ("nextplay-dev", "nextplay-dev-next", "nextplay-dev-sync", "nextplay-dev-status", "nextplay-dev-review", "nextplay-dev-verify",
                     "nextplay-dev-commit", "nextplay-dev-evidence", "nextplay-dev-finalize"):
            self.assertIn(name, skills)
        for name in skills:
            text = (root / ".claude/skills" / name / "SKILL.md").read_text()
            self.assertIn("disable-model-invocation: true", text, name)
        self.assertTrue((root / "dev/config/dev-v2.py").is_file())

    def test_qa_controller_demands_case_files_for_development_runs(self) -> None:
        text = (tw.REAL_ROOT / "qa/config/qa-run.py").read_text()
        self.assertIn("cases.json", text)
        self.assertIn('"baseline": "issue"', text)


if __name__ == "__main__":
    unittest.main(verbosity=2)
