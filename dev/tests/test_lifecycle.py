#!/usr/bin/env python3
"""Mock tests for the GitHub issue lifecycle, development-triggered QA and closure gates.

Everything runs in throw-away git repositories and a throw-away local "site" (see test_workflow.Sandbox).
No network, no database, no real GitHub MCP: the orchestrator's MCP calls are simulated by calling
`issue-status record` with what a read-back would report. Run:

    python3 -I dev/tests/test_lifecycle.py
"""

from __future__ import annotations

import importlib.util
import json
import subprocess
import sys
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("test_workflow", HERE / "test_workflow.py")
tw = importlib.util.module_from_spec(_spec)
sys.modules["test_workflow"] = tw
_spec.loader.exec_module(tw)
sh = tw.sh
GUARD = tw.REAL_ROOT / "dev/config/dev-guard.py"


class Lifecycle(tw.Base):
    def status(self, run: str, to: str, observed: str, *extra: str) -> tuple[int, dict | str]:
        return self.box.run("issue-status", "plan", run, "--to", to, "--observed", observed, *extra)

    def move(self, run: str, to: str, observed: str, state: str = "open") -> None:
        code, data = self.status(run, to, observed)
        self.assertEqual(code, 0, data)
        self.assertEqual(data["mcp_server"], "github_nps_issues")
        self.assertEqual(data["arguments"], {"owner": "nazrulislam01865", "repo": "NextPlaySportswear", "issue_number": 9001, "status": to})
        code, data = self.box.run("issue-status", "record", run, "--to", to, "--verified", to, "--state", state)
        self.assertEqual(code, 0, data)

    def ready_for_review(self, run: str) -> None:
        self.implement(run)
        self.passing_tests_and_review(run)

    # ----- status transitions
    def test_todo_to_in_progress_to_in_review(self) -> None:
        run = self.start_run()
        self.move(run, "In progress", "Todo")
        self.assertEqual(self.status(run, "In review", "In progress")[0], 1, "In review needs passing tests")
        self.ready_for_review(run)
        self.move(run, "In review", "In progress")
        history = self.box.run("show", run)[1]["issue_status"]["history"]
        self.assertEqual([(h["from"], h["to"]) for h in history], [("Todo", "In progress"), ("In progress", "In review")])

    def test_failed_qa_returns_to_in_progress(self) -> None:
        run = self.start_run()
        self.move(run, "In progress", "Todo")
        self.ready_for_review(run)
        self.move(run, "In review", "In progress")
        qa_run = self.authorize_and_start(run)
        report = self.write_qa_report(qa_run, passed=2, failed=1)
        self.box.qa("close")
        code, data = self.box.run("qa-attempt", run, "--result", "failed", "--qa-run", qa_run, "--report", report, "--failed", "AC1")
        self.assertEqual(data["next_issue_status"], "In progress")
        self.move(run, "In progress", "In review")

    def test_passed_qa_keeps_in_review_and_never_done_without_gates(self) -> None:
        run = self.start_run()
        self.move(run, "In progress", "Todo")
        self.ready_for_review(run)
        self.move(run, "In review", "In progress")
        self.qa_pass(run)
        code, data = self.status(run, "Done", "In review")
        self.assertEqual(code, 1)
        self.assertIn("approve", " ".join(data["problems"]))

    def test_illegal_and_foreign_transitions_are_refused(self) -> None:
        run = self.start_run()
        self.assertEqual(self.status(run, "Done", "Todo")[0], 1)
        self.assertEqual(self.status(run, "In review", "Todo")[0], 1)
        self.assertEqual(self.status(run, "Closed", "Todo")[0], 1, "unsupported status")
        self.assertEqual(self.status(run, "In progress", "Todo", "--repo", "someone/else")[0], 1, "cross-repository")
        self.assertEqual(self.status(run, "In progress", "Todo", "--issue", "77")[0], 1, "wrong issue number")
        self.assertEqual(self.status(run, "In progress", "Todo", "--repo", "NazrulIslam01865/nextplaysportswear")[0], 0)

    def test_no_status_write_without_user_authorization(self) -> None:
        code, data = self.box.run("init", "--issue", "9001", "--title", "t")
        self.assertEqual(self.status(data["run_id"], "In progress", "Todo")[0], 1)

    def test_issue_closed_or_changed_by_someone_else_is_not_touched(self) -> None:
        run = self.start_run()
        self.assertEqual(self.status(run, "In progress", "Done")[0], 1, "never reopen an issue closed by another user")
        self.move(run, "In progress", "Todo")
        code, data = self.status(run, "In review", "Backlog")
        self.assertEqual(code, 1)
        self.assertIn("external change", " ".join(data["problems"]))

    def test_record_requires_a_matching_read_back(self) -> None:
        run = self.start_run()
        self.assertEqual(self.box.run("issue-status", "record", run, "--to", "In progress", "--verified", "In progress", "--state", "open")[0], 1,
                         "nothing planned")
        self.status(run, "In progress", "Todo")
        self.assertEqual(self.box.run("issue-status", "record", run, "--to", "In progress", "--verified", "Todo", "--state", "open")[0], 1)
        self.assertIsNone(self.box.run("show", run)[1]["issue_status"]["current"], "a failed write is never recorded as done")

    # ----- QA authorization and handoff
    def test_every_qa_scope_runs_through_the_existing_controller(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        register = self.box.work / "qa-reports/issues/register.json"
        register.parent.mkdir(parents=True, exist_ok=True)
        register.write_text(json.dumps({"issues": [{"id": "NPQA-1", "status": "open"}]}))
        for scope, modules, mode in (("issue", "", "issue"), ("module", "CART", "module"), ("multi-module", "CART,PDP", "module"),
                                     ("regression", "", "regression"), ("full", "", "full")):
            qa_run = self.authorize_and_start(run, scope, modules)
            active = json.loads((self.box.work / "qa-reports/runs/ACTIVE.json").read_text())
            self.assertEqual((active["mode"], active["dev_scope"], active["dev_run"], active["dev_issue"]), (mode, scope, run, 9001))
            self.assertEqual(active["approvals"], [], "no state-changing approval is ever implied")
            self.box.qa("close")

    def test_qa_scope_rules(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        for args in (("--scope", "everything"), ("--scope", "module"), ("--scope", "module", "--modules", "A,B"),
                     ("--scope", "multi-module", "--modules", "A"), ("--scope", "issue", "--approvals", "login"),
                     ("--scope", "full", "--approvals", "payments")):
            self.assertEqual(self.box.run("qa-authorize", run, *args, "--user-decision", "go")[0], 1, args)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "full", "--approvals", "login", "--user-decision", "go", "--explicit-full", "the user explicitly asked for full QA")[0], 0)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "full", "--approvals", "login", "--user-decision", "go")[0], 1,
                         "V3: full website QA only on the user's explicit request")

    def test_qa_cannot_be_authorized_without_user_decision_or_dev_authorization(self) -> None:
        code, data = self.box.run("init", "--issue", "9001", "--title", "t")
        run = data["run_id"]
        self.assertEqual(self.box.run("set", run, 'modified_files=["app.txt"]')[0], 1, "no implementation before authorization")
        (self.box.work / "app.txt").write_text("v2 fixed\n")
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[0], 1, "developer never authorized")
        self.box.run("authorize-dev", run, "--user-message", "ok")
        self.classify_as_bug(run)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "  ")[0], 1)

    def test_unauthorized_qa_is_refused_by_the_controller(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.confirm_isolation()
        self.assertEqual(self.box.qa("start-dev", "dev-reports/runs/nothing/qa-auth-x.json")[0], 1)
        forged = self.box.work / f"dev-reports/runs/{run}/qa-auth-FORGED.json"
        forged.write_text(json.dumps({"id": "F", "status": "authorized", "scope": "full", "modules": [], "run_id": run, "issue": 9001,
                                      "repository": "nazrulislam01865/NextPlaySportswear", "fingerprint": "x", "expires_at": "2999-01-01T00:00:00+00:00"}))
        code, text = self.box.qa("start-dev", str(forged.relative_to(self.box.work)))
        self.assertEqual(code, 1, "a forged record cannot match the implementation fingerprint")
        self.assertFalse((self.box.work / "qa-reports/runs/ACTIVE.json").exists())

    def test_authorization_is_single_use_and_expires(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.confirm_isolation()
        data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[1]
        self.assertEqual(self.box.qa("start-dev", data["file"])[0], 0)
        self.box.qa("close")
        code, text = self.box.qa("start-dev", data["file"])
        self.assertEqual(code, 1)
        self.assertIn("already used", text)
        data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[1]
        path = self.box.work / data["file"]
        record = json.loads(path.read_text())
        record["expires_at"] = "2000-01-01T00:00:00+00:00"
        path.write_text(json.dumps(record))
        self.assertIn("expired", self.box.qa("start-dev", data["file"])[1])

    def test_authorization_needs_the_standing_isolation_confirmation_and_one_active_run(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[1]
        code, text = self.box.qa("start-dev", data["file"])
        self.assertEqual(code, 1)
        self.assertIn("confirmation", text)
        self.confirm_isolation()
        self.assertEqual(self.box.qa("start-dev", data["file"])[0], 0)
        data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[1]
        self.assertIn("active", self.box.qa("start-dev", data["file"])[1], "no concurrent QA runs")

    def test_changed_implementation_after_authorization_is_refused(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.confirm_isolation()
        data = self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "go")[1]
        (self.box.work / "app.txt").write_text("edited after authorization\n")
        code, text = self.box.qa("start-dev", data["file"])
        self.assertEqual(code, 1)
        self.assertIn("code changed", text)

    def test_changed_implementation_after_qa_is_refused(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        qa_run = self.authorize_and_start(run)
        report = self.write_qa_report(qa_run)
        self.box.qa("close")
        (self.box.work / "app.txt").write_text("edited during QA\n")
        code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)
        self.assertEqual(code, 1)
        self.assertIn("changed", json.dumps(data))

    def test_invalid_qa_results_are_never_passed(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        for others in ({"failed": 1}, {"blocked": 1}, {"skipped": 1}, {"untested": 1}):
            qa_run = self.authorize_and_start(run)
            report = self.write_qa_report(qa_run, passed=2, **others)
            self.box.qa("close")
            code, data = self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)
            self.assertEqual(code, 1, others)
        qa_run = self.authorize_and_start(run)
        report = self.write_qa_report(qa_run)
        (self.box.work / "qa-reports/runs" / qa_run / "finish-check.json").unlink()
        self.box.qa("close")
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)[0], 1, "missing finish check")
        (self.box.work / "qa-reports/runs" / qa_run / "report.json").write_text("{not json")
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", report)[0], 1, "unreadable report")
        self.assertNotEqual(self.box.run("show", run)[1]["status"], "qa_passed")

    def test_qa_run_of_another_authorization_cannot_be_borrowed(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.write_qa_report("QA-20300101-000000-full")
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", "QA-20300101-000000-full",
                                      "--report", "qa-reports/runs/QA-20300101-000000-full/report.md")[0], 1)

    def test_targeted_then_full_needs_both(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.assertEqual(self.box.run("qa-plan", run, "--scopes", "issue,full", "--explicit-full", "the user explicitly asked for full QA")[0], 0)
        self.qa_pass(run, "issue")
        self.assertEqual(self.box.run("show", run)[1]["status"], "qa_partial")
        self.assertEqual(self.approve(run)[0], 1, "targeted QA alone is not enough for a targeted-then-full plan")
        self.qa_pass(run, "full")
        self.assertEqual(self.box.run("show", run)[1]["status"], "qa_passed")

    def test_existing_standalone_qa_commands_are_unchanged(self) -> None:
        self.confirm_isolation()
        code, text = self.box.qa("start", "smoke")
        self.assertEqual(code, 0, text)
        self.assertIn("QA RUN AUTHORIZED", text)
        active = json.loads((self.box.work / "qa-reports/runs/ACTIVE.json").read_text())
        self.assertNotIn("dev_run", active)
        self.assertEqual(self.box.qa("start", "bogus")[0], 1)
        self.assertEqual(self.box.qa("start", "full")[0], 1, "second active run refused")
        self.assertEqual(self.box.qa("close")[0], 0)
        self.assertEqual(self.box.qa("status")[0], 0)

    def test_retry_limit_after_three_failed_corrections(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        for n in range(3):
            qa_run = self.authorize_and_start(run)
            report = self.write_qa_report(qa_run, passed=1, failed=1)
            self.box.qa("close")
            _, data = self.box.run("qa-attempt", run, "--result", "failed", "--qa-run", qa_run, "--report", report, "--failed", "AC1")
            if n < 2:
                self.assertEqual(data["status"], "needs_fix")
                (self.box.work / "app.txt").write_text(f"correction {n}\n")
                self.passing_tests_and_review(run)
        self.assertEqual(data["status"], "blocked")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "issue", "--user-decision", "again")[0], 1)

    # ----- approval, commit, push, closure
    def passed_run(self, branch: str, *extra: str) -> tuple[str, str]:
        run = self.start_run()
        self.move(run, "In progress", "Todo")
        self.ready_for_review(run)
        self.move(run, "In review", "In progress")
        self.qa_pass(run)
        code, data = self.approve(run, branch, *extra)
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("commit-gate", run)[0], 0)
        self.assertEqual(self.box.run("stage-check", run, "app.txt")[0], 0)
        sh(self.box.work, "git", "add", "--", "app.txt")
        sh(self.box.work, "git", "commit", "-m", "Fix\n\nRefs #9001")
        return run, sh(self.box.work, "git", "rev-parse", "HEAD")

    def push(self, run: str, sha: str, branch: str) -> dict:
        sh(self.box.work, "git", "push", "origin", f"HEAD:{branch}")
        remote = sh(self.box.work, "git", "ls-remote", "origin", f"refs/heads/{branch}").split()[0]
        code, data = self.box.run("record-commit", run, "--sha", sha, "--push-status", "pushed", "--remote-sha", remote)
        self.assertEqual(code, 0, data)
        return data

    def comment(self, run: str, gate: dict, sha: str, branch: str, extra: str = "") -> str:
        state = self.box.run("show", run)[1]
        qa_run = next(a["qa_run"] for a in state["qa"]["attempts"] if a["result"] == "passed")
        return (f"Implementation completed\n\nRoot cause: x\n\nAcceptance criteria: all PASS (QA run {qa_run})\n"
                f"Commit {sha} on `{branch}`\n{extra}\n{gate['marker']}\n")

    def check_and_record_comment(self, run: str, sha: str, branch: str) -> None:
        gate = self.box.run("finalize-check", run)[1]
        self.assertEqual(self.box.run("comment-check", run, stdin=self.comment(run, gate, sha, branch))[0], 0)
        self.assertEqual(self.box.run("completion-record", run, "--comment-url", "https://example.invalid/c/1")[0], 0)

    def test_successful_authorized_completion_on_the_completion_branch(self) -> None:
        run, sha = self.passed_run("main", "--allow-main", "--close-issue")
        self.push(run, sha, "main")
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(code, 0, gate)
        self.assertTrue(gate["reached_completion_branch"])
        marker = gate["marker"]
        good = self.comment(run, gate, sha, "main")
        self.assertIn(sha, marker)
        self.assertEqual(self.status(run, "Done", "In review")[0], 1, "comment must be posted first")
        self.assertEqual(subprocess.run([sys.executable, "-I", str(tw.SCRIPT), "comment-check", run], cwd=self.box.work, input="no marker",
                                        capture_output=True, text=True, env={**tw.GIT_ENV, "NEXTPLAY_DEV_ROOT": str(self.box.work)}).returncode, 1)
        self.assertEqual(self.box.run("comment-check", run, stdin=good + "see /Users/me/.private")[0], 1, "private path")
        self.assertEqual(self.box.run("comment-check", run, stdin=good)[0], 0)
        self.assertEqual(self.box.run("completion-record", run, "--comment-url", "https://example.invalid/c/1")[0], 0)
        self.assertEqual(self.box.run("comment-check", run, stdin=good)[0], 1, "duplicate comment prevented")
        self.assertEqual(self.box.run("finalize-record", run)[0], 1, "not Done yet")
        self.move(run, "Done", "In review", "closed")
        self.assertEqual(self.box.run("finalize-record", run)[0], 0)
        self.assertEqual(self.box.run("show", run)[1]["status"], "done")
        self.assertEqual(self.box.run("list", "--incomplete")[1]["runs"], [])

    def test_done_must_read_back_closed(self) -> None:
        run, sha = self.passed_run("main", "--allow-main", "--close-issue")
        self.push(run, sha, "main")
        self.check_and_record_comment(run, sha, "main")
        self.assertEqual(self.status(run, "Done", "In review")[0], 0)
        self.assertEqual(self.box.run("issue-status", "record", run, "--to", "Done", "--verified", "Done", "--state", "open")[0], 1)

    def test_push_to_unmerged_feature_branch_does_not_close(self) -> None:
        run, sha = self.passed_run("issue/9001-fix", "--close-issue")
        self.push(run, sha, "issue/9001-fix")
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(code, 1)
        self.assertFalse(gate["can_close"])
        self.assertIn("In review", gate["hold"])
        self.assertEqual(self.box.run("completion-record", run, "--comment-url", "u")[0], 1)
        self.assertEqual(self.status(run, "Done", "In review")[0], 1)

    def test_feature_branch_closure_only_when_explicitly_authorized(self) -> None:
        run, sha = self.passed_run("issue/9001-fix", "--close-issue", "--allow-feature-close")
        self.push(run, sha, "issue/9001-fix")
        self.assertEqual(self.box.run("finalize-check", run)[0], 0)

    def test_push_without_closure_approval_never_closes(self) -> None:
        run, sha = self.passed_run("main", "--allow-main")
        self.push(run, sha, "main")
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(code, 1)
        self.assertIn("did not approve closing", " ".join(gate["problems"]))
        self.assertEqual(self.status(run, "Done", "In review")[0], 1)

    def test_failed_push_and_unverified_remote_keep_the_issue_open(self) -> None:
        run, sha = self.passed_run("main", "--allow-main", "--close-issue")
        code, data = self.box.run("record-commit", run, "--sha", sha, "--push-status", "failed")
        self.assertEqual(data["status"], "push_failed")
        self.assertEqual(self.box.run("finalize-check", run)[0], 1)
        code, data = self.box.run("record-commit", run, "--sha", sha, "--push-status", "pushed", "--remote-sha", "0" * 40)
        self.assertEqual(code, 1, "remote SHA must equal the commit")
        self.assertEqual(self.box.run("finalize-check", run)[0], 1)

    def test_failed_commit_leaves_state_approved_but_not_closable(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.qa_pass(run)
        self.assertEqual(self.approve(run, "main", "--allow-main", "--close-issue")[0], 0)
        self.assertEqual(self.box.run("finalize-check", run)[0], 1)
        self.assertEqual(self.box.run("record-commit", run, "--sha", "abc", "--push-status", "failed")[1]["status"], "push_failed")

    def test_approval_is_bound_to_the_issue(self) -> None:
        run = self.start_run()
        self.ready_for_review(run)
        self.qa_pass(run)
        self.assertEqual(self.box.run("approve", run, "--decision", "approved", "--message", "m", "--branch", "x", "--issue", "9002")[0], 1)
        self.assertEqual(self.box.run("approve", run, "--decision", "approved", "--message", "m", "--branch", "x")[0], 1)

    def test_interrupted_finalization_is_resumable(self) -> None:
        run, sha = self.passed_run("main", "--allow-main", "--close-issue")
        self.push(run, sha, "main")
        self.check_and_record_comment(run, sha, "main")
        # session ends here: comment posted, issue not yet Done
        resumed = self.box.run("resume")[1]["open_runs"][0]
        self.assertEqual((resumed["run_id"], resumed["status"], resumed["issue_status"]), (run, "pushed", "In review"))
        self.assertTrue(any("not finalized" in n for n in resumed["notes"]))
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(gate["next"], "issue-status plan --to Done")
        self.move(run, "Done", "In review", "closed")
        self.assertEqual(self.box.run("finalize-record", run)[0], 0)

    def test_run_state_cannot_be_forged_through_set(self) -> None:
        run = self.start_run()
        for pair in ('issue_status={"current":"Done"}', 'completion={"comment_url":"x"}', 'dev_authorization={"x":1}', "status=pushed", "status=abandoned"):
            self.assertEqual(self.box.run("set", run, pair)[0], 2, pair)

    # ----- concurrency, cancellation, retrieval
    def test_one_unfinished_run_at_a_time_and_cancel_keeps_files(self) -> None:
        run = self.start_run()
        self.implement(run)
        code, data = self.box.run("init", "--issue", "9002", "--title", "other")
        self.assertEqual(code, 1)
        self.assertIn("unfinished", data["error"])
        head = sh(self.box.work, "git", "rev-parse", "HEAD")
        code, data = self.box.run("cancel", run, "--reason", "changed my mind")
        self.assertEqual(code, 0, data)
        self.assertEqual((self.box.work / "app.txt").read_text(), "v2 fixed\n", "cancel never reverts source changes")
        self.assertEqual(sh(self.box.work, "git", "rev-parse", "HEAD"), head)
        self.assertEqual(self.box.run("cancel", run, "--reason", "again")[0], 1)
        self.assertEqual(self.box.run("init", "--issue", "9002", "--title", "other")[0], 0)

    def test_mcp_unavailable_or_wrong_issue_is_not_fabricated(self) -> None:
        code, text = self.box.run("sanitize-issue", stdin="")
        self.assertNotEqual(code, 0, "an empty or failed MCP response must not produce an issue")
        code, data = self.box.run("sanitize-issue", stdin=json.dumps({"message": "Not Found"}))
        self.assertFalse(data.get("title"), data)


class SubagentGuard(unittest.TestCase):
    def verdict(self, tool: str, **tool_input: str) -> int:
        return subprocess.run([sys.executable, "-I", str(GUARD)], input=json.dumps({"tool_name": tool, "tool_input": tool_input}),
                              capture_output=True, text=True).returncode

    def test_developer_and_reviewer_cannot_advance_state_or_touch_git_and_github(self) -> None:
        blocked = ("git commit -m x", "git push origin main", "git stash", "git reset --hard", "git checkout -b x", "git add -A", "git clean -fd",
                   "python3 dev/config/dev-run.py approve R", "python3 dev/config/dev-run.py qa-authorize R", "python3 dev/config/dev-run.py issue-status plan R",
                   "python3 dev/config/dev-run.py qa-attempt R", "python3 dev/config/dev-run.py finalize-record R", "python3 qa/config/qa-run.py start full",
                   "gh issue close 2", "curl https://api.github.com/repos/x/y/issues/2", "claude mcp list", "git status --force")
        for command in blocked:
            self.assertEqual(self.verdict("Bash", command=command), 2, command)

    def test_read_only_commands_are_allowed(self) -> None:
        for command in ("git status", "git diff HEAD", "git log -3", "python3 dev/config/dev-run.py fingerprint", "python3 dev/config/dev-run.py show R",
                        "node --test tests/frontend/x.test.mjs", "php -l app/X.php"):
            self.assertEqual(self.verdict("Bash", command=command), 0, command)

    def test_protected_files_are_not_writable(self) -> None:
        root = tw.REAL_ROOT
        for rel in ("dev/config/dev-run.py", "qa/config/qa-run.py", "dev-reports/runs/x/state.json", "qa-reports/runs/ACTIVE.json", ".claude/settings.json"):
            self.assertEqual(self.verdict("Write", file_path=str(root / rel)), 2, rel)
        self.assertEqual(self.verdict("Edit", file_path=str(root / "resources/js/app.js")), 0)
        self.assertEqual(self.verdict("Write", file_path="/etc/hosts"), 2)

    def test_agent_files_wire_the_guard_and_have_no_mcp_tools(self) -> None:
        for name in ("nextplay-developer", "nextplay-code-reviewer"):
            text = (tw.REAL_ROOT / f".claude/agents/{name}.md").read_text()
            front = text.split("---")[1]
            self.assertIn("dev/config/dev-guard.py", front)
            self.assertNotIn("mcp__", next(line for line in front.splitlines() if line.startswith("tools:")), "no GitHub write tools")
        qa = (tw.REAL_ROOT / ".claude/agents/website-qa.md").read_text().split("---")[1]
        self.assertNotIn("github", qa)


class SkillCatalogue(unittest.TestCase):
    DEV = ("nextplay-dev", "nextplay-dev-next", "nextplay-dev-sync", "nextplay-dev-review", "nextplay-dev-verify", "nextplay-dev-commit",
           "nextplay-dev-status", "nextplay-dev-resume", "nextplay-dev-cancel", "nextplay-dev-finalize", "nextplay-dev-issue-status",
           "nextplay-dev-bug", "nextplay-dev-design", "nextplay-dev-feature", "nextplay-dev-enhance", "nextplay-dev-optimize")

    def front(self, name: str) -> str:
        return (tw.REAL_ROOT / f".claude/skills/{name}/SKILL.md").read_text().split("---")[1]

    def test_all_sixteen_dev_skills_are_manual_project_skills(self) -> None:
        for name in self.DEV:
            front = self.front(name)
            self.assertIn(f"name: {name}\n", front)
            self.assertIn("disable-model-invocation: true", front, name)

    def test_only_orchestrating_skills_can_write_to_github(self) -> None:
        writers = {n for n in self.DEV if "update_issue_status" in self.front(n) or "add_issue_comment" in self.front(n)}
        self.assertEqual(writers, {"nextplay-dev", "nextplay-dev-verify", "nextplay-dev-resume", "nextplay-dev-finalize", "nextplay-dev-issue-status",
                              "nextplay-dev-bug", "nextplay-dev-design", "nextplay-dev-feature", "nextplay-dev-enhance", "nextplay-dev-optimize"})
        for name in self.DEV:
            self.assertNotIn("Bash(git push", self.front(name))
            self.assertNotIn("Bash(git commit", self.front(name))

    def test_existing_qa_skills_and_agent_are_present(self) -> None:
        for name in ("qa", "nextplay-qa-admin", "nextplay-qa-api", "nextplay-qa-frontend", "nextplay-qa-full", "nextplay-qa-mobile",
                     "nextplay-qa-performance", "nextplay-qa-regression", "nextplay-qa-security", "nextplay-qa-smoke", "nextplay-qa-ui"):
            self.assertTrue((tw.REAL_ROOT / f".claude/skills/{name}/SKILL.md").is_file(), name)
        self.assertTrue((tw.REAL_ROOT / ".claude/agents/website-qa.md").is_file())
        self.assertEqual(len(list((tw.REAL_ROOT / ".claude/agents").glob("*.md"))), 3, "no extra agent was created")


if __name__ == "__main__":
    unittest.main(verbosity=2)
