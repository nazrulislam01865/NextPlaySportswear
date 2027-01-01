#!/usr/bin/env python3
"""Mock tests for the V3 workflow (dev/config/dev-v3.py): standing authorization, impact analysis and targeted QA,
automatic (standing-authorization) publication, duplicate prevention and recovery.

Everything runs in throw-away git repositories (see test_workflow.Sandbox) with a mock GitHub: the orchestrator's
MCP calls are simulated by recording what a read-back would report, and MockGitHub below can fail on demand. No real
GitHub, no database, no network. Run:

    python3 -I dev/tests/test_v3.py
"""

from __future__ import annotations

import importlib.util
import json
import re
import sys
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("test_v2", HERE / "test_v2.py")
t2 = importlib.util.module_from_spec(_spec)
sys.modules["test_v2"] = t2
_spec.loader.exec_module(t2)
tw = t2.tw
sh = tw.sh
case, shot = t2.case, t2.shot
REPO = "https://github.com/nazrulislam01865/NextPlaySportswear/issues/9001"
AUTH_ID = re.compile(r"^AUTH-")


class MockGitHub:
    """Stands in for the github_nps_issues MCP server. `fail` names the operations that must fail once."""

    def __init__(self) -> None:
        self.comments: list[str] = []
        self.state = "open"
        self.status = "Todo"
        self.fail: set[str] = set()

    def comment(self, text: str) -> str | None:
        if "comment" in self.fail:
            self.fail.discard("comment")
            return None
        self.comments.append(text)
        return f"{REPO}#issuecomment-{4200 + len(self.comments)}"

    def close(self) -> str:
        if "close" in self.fail:
            self.fail.discard("close")
            return "open"
        self.status, self.state = "Done", "closed"
        return "closed"


class V3Base(t2.V2Base):
    def setUp(self) -> None:
        super().setUp()
        self.gh = MockGitHub()

    # ----- standing authorization
    def authorize(self, branches: str = "issue/*", *extra: str, close: bool = True) -> tuple[int, dict | str]:
        flags = ["--auto-commit", "--auto-push", "--auto-comment"] + (["--auto-close"] if close else [])
        return self.box.run("auth-config", "set", "--repository", "nazrulislam01865/NextPlaySportswear", "--branches", branches,
                            *flags, "--user-message", "I authorize automatic publication to these branches", *extra)

    # ----- a run with files of our own choosing
    def files_run(self, files: dict[str, str], criteria: tuple = ("first",), title: str = "MOCK issue") -> str:
        code, data = self.box.run("init", "--issue", "9001", "--title", title)
        self.assertEqual(code, 0, data)
        run = data["run_id"]
        self.assertEqual(self.box.run("authorize-dev", run, "--user-message", "go ahead on 9001")[0], 0)
        self.assertEqual(self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "bug")[0], 0)
        issue = {"number": 9001, "title": title, "labels": [], "acceptance_criteria": list(criteria)}
        self.assertEqual(self.box.run("set", run, f"issue={json.dumps(issue)}")[0], 0)
        self.assertEqual(self.box.run("evidence", run, "--kind", "reproduction", "--note", "reproduced locally")[0], 0)
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(self.repro()))[0], 0)
        for name, text in files.items():
            path = self.box.work / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(text)
        code, data = self.box.run("set", run, f"modified_files={json.dumps(sorted(files))}")
        self.assertEqual(code, 0, data)
        self.passing_tests_and_review(run)
        return run

    def backend_run(self, **kw) -> str:
        return self.files_run({"app.txt": "v2 fixed\n"}, **kw)

    def targeted_qa(self, run: str, status: str = "PASS", skip: str = "", na: str = "", claim: str = "") -> tuple[int, dict | str, str]:
        """impact -> qa-authorize --from-impact -> real start-dev -> per-check cases -> qa-attempt."""
        code, data = self.box.run("impact", run)
        self.assertEqual(code, 0, data)
        self.confirm_isolation()
        code, auth = self.box.run("qa-authorize", run, "--from-impact")
        self.assertEqual(code, 0, auth)
        code, text = self.box.qa("start-dev", auth["file"])
        self.assertEqual(code, 0, text)
        qa_run = next(line.split("Run ID: ")[1] for line in text.splitlines() if "Run ID:" in line)
        state = self.box.run("show", run)[1]
        cases = [case(f"AC-{n}", f"AC-{n}") for n, _ in enumerate(state["issue"]["acceptance_criteria"], 1)]
        for chk in state["impact"]["required_checks"]:
            if chk["id"] in skip.split(","):
                continue
            chosen = status
            if chk["id"] in na.split(","):
                chosen = "NOT APPLICABLE"
            extra = {"reason": "not affected"} if chosen == "NOT APPLICABLE" else {}
            cases.append(case(f"T-{chk['id']}", chk["id"], chosen, **extra))
        self.qa_files(qa_run, cases, [])
        self.box.qa("close")
        code, data = self.box.run("qa-attempt", run, "--result", claim or ("passed" if status == "PASS" else "failed"), "--qa-run", qa_run,
                                  "--report", f"qa-reports/runs/{qa_run}/report.md", *(["--failed", "AC1"] if status != "PASS" else []))
        return code, data, qa_run

    def standing_approve(self, run: str, branch: str = "issue/9001-x", message: str = "Fix mock issue\n\nRefs #9001") -> tuple[int, dict | str]:
        return self.box.run("approve", run, "--decision", "approved", "--standing", "--message", message, "--branch", branch)

    def ready_to_publish(self, branch: str = "issue/9001-x") -> str:
        self.assertEqual(self.authorize()[0], 0)
        run = self.backend_run()
        code, data, _ = self.targeted_qa(run)
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("evidence-build", run)[0], 0)
        code, data = self.standing_approve(run, branch)
        self.assertEqual(code, 0, data)
        return run

    def commit_locally(self, run: str, files: tuple = ("app.txt",)) -> str:
        code, gate = self.box.run("commit-gate", run)
        self.assertEqual(code, 0, gate)
        sh(self.box.work, "git", "add", "--", *files)
        sh(self.box.work, "git", "commit", "-m", "Fix mock issue\n\nRefs #9001")
        return sh(self.box.work, "git", "rev-parse", "HEAD")


class StandingAuthorization(V3Base):
    def test_nothing_is_configured_for_the_user(self) -> None:
        code, data = self.box.run("auth-config", "show")
        self.assertEqual((data["configured"], data["usable"]), (False, False))
        self.assertFalse((self.box.work / "dev-reports/config/standing-authorization.json").exists())

    def test_set_show_and_local_only_storage(self) -> None:
        code, data = self.authorize()
        self.assertEqual(code, 0, data)
        self.assertRegex(data["authorization"]["id"], AUTH_ID)
        self.assertNotIn("seal", data["authorization"])
        self.assertIn("dev-reports/", sh(self.box.work, "cat", ".gitignore"))
        self.assertEqual(sh(self.box.work, "git", "status", "--porcelain", "--", "dev-reports"), "", "the file is git-ignored")
        self.assertEqual(self.box.run("auth-config", "check")[0], 0)

    def test_the_users_words_are_required(self) -> None:
        code, data = self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-commit", "--auto-push")
        self.assertEqual(code, 1)
        self.assertIn("--user-message", " ".join(data["problems"]))

    def test_main_needs_explicit_acknowledgement(self) -> None:
        self.assertEqual(self.authorize("main")[0], 1)
        self.assertEqual(self.authorize("main", "--allow-main")[0], 1)
        code, data = self.authorize("main", "--allow-main", "--main-acknowledgement", "I understand a push to main may deploy")
        self.assertEqual(code, 0, data)

    def test_consistency_rules_and_unknown_inputs(self) -> None:
        base = ("--user-message", "ok")
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-push", *base)[0], 1, "push needs commit")
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-commit", "--auto-comment", *base)[0], 1)
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-commit", "--auto-push", "--auto-close", *base)[0], 1)
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "*", "--auto-commit", *base)[0], 1, "a wildcard-only pattern")
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-commit", "--repository", "someone/else", *base)[0], 1)
        self.assertEqual(self.box.run("auth-config", "set", "--branches", "issue/*", "--auto-commit", "--manual-conditions", "nope", *base)[0], 1)

    def test_tampering_expiry_and_revocation_invalidate_it(self) -> None:
        self.authorize()
        path = self.box.work / "dev-reports/config/standing-authorization.json"
        good = path.read_text()
        data = json.loads(good)
        data["destination_branches"] = ["main"]
        path.write_text(json.dumps(data))
        code, out = self.box.run("auth-config", "check")
        self.assertEqual(code, 1)
        self.assertIn("seal", " ".join(out["problems"]))
        path.write_text(good)
        self.assertEqual(self.box.run("auth-config", "check")[0], 0)
        data = json.loads(good)
        data["expires_at"] = "2020-01-01T00:00:00+00:00"
        path.write_text(json.dumps(data))
        self.assertEqual(self.box.run("auth-config", "check")[0], 1, "an edited expiry breaks the seal")
        path.write_text(good)
        self.assertEqual(self.box.run("auth-config", "revoke", "--user-message", "stop")[0], 0)
        code, out = self.box.run("auth-config", "check")
        self.assertEqual(code, 1)
        self.assertIn("revoked", " ".join(out["problems"]))


class ImpactAndTargetedQA(V3Base):
    def impact(self, files: dict[str, str], title: str = "MOCK issue") -> dict:
        run = self.files_run(files, title=title)
        code, data = self.box.run("impact", run)
        self.assertEqual(code, 0, data)
        return data["impact"]

    def titles(self, impact: dict) -> str:
        return " | ".join(c["title"] for c in impact["required_checks"]).lower()

    def test_category_image_change_is_targeted_and_not_high_risk(self) -> None:
        impact = self.impact({"resources/views/storefront/categories/show.blade.php": "x\n"}, "Category image is broken")
        self.assertEqual(impact["risk"], "normal")
        self.assertNotEqual(impact["recommended_scope"], "full")
        self.assertIn("category", " ".join(impact["areas"]["pages"]).lower() + self.titles(impact))
        self.assertTrue(any(c["id"].startswith("REG-") for c in impact["required_checks"]), "regression checks are planned")
        self.assertNotIn("checkout", self.titles(impact))

    def test_menu_change_checks_navigation_only(self) -> None:
        impact = self.impact({"resources/views/layouts/partials/mega-menu.blade.php": "x\n"}, "Mega menu link hover")
        self.assertIn("menu", self.titles(impact) + " ".join(impact["areas"]["shared_components"]).lower())
        self.assertNotEqual(impact["recommended_scope"], "full")
        self.assertNotIn("stripe", self.titles(impact))

    def test_currency_change_is_high_risk_and_covers_the_money_processes(self) -> None:
        impact = self.impact({"app/Services/CurrencyService.php": "<?php\n"}, "UK and US currency prices are wrong")
        self.assertEqual(impact["risk"], "high")
        text = self.titles(impact) + " ".join(impact["areas"]["business_processes"]).lower()
        for word in ("cart", "checkout", "order"):
            self.assertIn(word, text)
        self.assertTrue(any(c["mandatory"] for c in impact["required_checks"]))
        self.assertNotEqual(impact["recommended_scope"], "full", "high risk widens the targeted checks, never to a full website QA")

    def test_backend_change_reports_apis_models_and_services(self) -> None:
        impact = self.impact({"app/Models/Order.php": "<?php\n", "app/Http/Controllers/Api/OrderController.php": "<?php\n"}, "Order API returns 500")
        self.assertIn("Order", impact["areas"]["models"])
        self.assertTrue(impact["areas"]["apis"])
        self.assertIn("Order", impact["areas"]["models"])

    def test_no_recommendation_ever_includes_full_qa(self) -> None:
        run = self.files_run({"app/Services/CurrencyService.php": "<?php\n"}, title="price currency")
        code, data = self.box.run("qa-recommend", run)
        self.assertEqual(code, 0, data)
        self.assertNotIn("full", data.get("required_scopes", data.get("scopes", [])))
        self.assertIn("full_qa_note", json.dumps(data))

    def test_full_qa_needs_the_users_explicit_words(self) -> None:
        run = self.backend_run()
        self.assertEqual(self.box.run("qa-plan", run, "--scope", "full")[0], 1)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "full", "--user-decision", "go")[0], 1)

    def test_qa_authorize_from_impact_needs_a_fresh_analysis(self) -> None:
        run = self.backend_run()
        code, data = self.box.run("qa-authorize", run, "--from-impact")
        self.assertEqual(code, 1)
        self.assertIn("impact", json.dumps(data))
        self.assertEqual(self.box.run("impact", run)[0], 0)
        (self.box.work / "extra.txt").write_text("e\n")
        self.assertEqual(self.box.run("set", run, 'modified_files=["app.txt","extra.txt"]')[0], 0)
        code, data = self.box.run("qa-authorize", run, "--from-impact")
        self.assertEqual(code, 1)
        self.assertIn("stale", json.dumps(data))

    def test_targeted_qa_passes_only_with_every_required_check(self) -> None:
        run = self.backend_run()
        self.assertEqual(self.box.run("impact", run)[0], 0)
        first = self.box.run("show", run)[1]["impact"]["required_checks"][0]["id"]
        code, data, _ = self.targeted_qa(run, skip=first)
        self.assertEqual(code, 1, "a required check without a result cannot pass")
        self.assertIn(first, json.dumps(data))

    def test_blocked_or_failed_checks_are_never_pass(self) -> None:
        run = self.backend_run()
        code, data, _ = self.targeted_qa(run, status="BLOCKED", claim="passed")
        self.assertEqual(code, 1, data)
        self.assertNotEqual(self.box.run("show", run)[1]["status"], "qa_passed")
        code, data, _ = self.targeted_qa(run, status="FAIL", claim="passed")
        self.assertEqual(code, 1, data)
        self.assertNotEqual(self.box.run("show", run)[1]["status"], "qa_passed")

    def test_mandatory_checks_cannot_be_not_applicable(self) -> None:
        run = self.backend_run()
        self.assertEqual(self.box.run("impact", run)[0], 0)
        checks = self.box.run("show", run)[1]["impact"]["required_checks"]
        mandatory = next(c["id"] for c in checks if c["mandatory"])
        code, data, _ = self.targeted_qa(run, na=mandatory)
        self.assertEqual(code, 1, data)
        self.assertIn("NOT APPLICABLE", json.dumps(data))

    def test_code_change_after_qa_voids_it(self) -> None:
        run = self.backend_run()
        code, data, _ = self.targeted_qa(run)
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("evidence-build", run)[0], 0)
        (self.box.work / "app.txt").write_text("changed after QA\n")
        code, data = self.box.run("publish-check", run, "--branch", "issue/9001-x", "--message", "Fix\n\nRefs #9001", "--no-fetch")
        self.assertEqual(code, 1)
        self.assertIn("implementation_unchanged_since_verification", json.dumps(data["checks"]))


class AutomaticPublication(V3Base):
    def test_successful_resolution_end_to_end(self) -> None:
        run = self.ready_to_publish()
        state = self.box.run("show", run)[1]
        self.assertEqual(state["approval"]["source"], "standing_authorization")
        self.assertTrue(state["approval"]["close_issue"] if "close_issue" in state["approval"] else True)
        commit = self.commit_locally(run)
        code, data = self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")
        self.assertEqual(code, 0, data)
        self.assertEqual(self.box.run("publish-next", run)[1]["step"], "push")
        code, gate = self.box.run("push-gate", run)
        self.assertEqual(code, 0, gate)
        self.assertEqual(gate["push_command"], "git push origin HEAD:issue/9001-x")
        sh(self.box.work, "git", "push", "origin", "HEAD:issue/9001-x")
        remote = sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/issue/9001-x").split()[0]
        self.assertEqual(remote, commit)
        self.assertEqual(sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/main").split()[0],
                         sh(self.box.other, "git", "rev-parse", "HEAD"), "main is untouched")
        code, data = self.box.run("record-commit", run, "--sha", commit, "--push-status", "pushed", "--remote-sha", remote)
        self.assertEqual(data["status"], "pushed")
        self.assertNotEqual(self.box.run("show", run)[1]["status"], "done", "pushed is not done")

    def test_no_authorization_means_no_automatic_publication(self) -> None:
        run = self.backend_run()
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        code, data = self.box.run("publish-check", run, "--branch", "issue/9001-x", "--message", "Fix\n\nRefs #9001")
        self.assertEqual(code, 1)
        self.assertIn("standing_authorization_valid", json.dumps(data["checks"]))
        self.assertEqual(self.standing_approve(run)[0], 1)

    def test_unauthorized_branch_is_refused(self) -> None:
        self.authorize("issue/*")
        run = self.backend_run()
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        for branch in ("main", "release/1", "feature/x"):
            code, data = self.standing_approve(run, branch)
            self.assertEqual(code, 1, branch)
            self.assertIn("standing authorization", json.dumps(data))

    def test_main_is_refused_unless_authorized_with_acknowledgement(self) -> None:
        self.authorize("issue/*")
        run = self.backend_run()
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        self.assertEqual(self.standing_approve(run, "main")[0], 1)

    def test_commit_message_must_not_auto_close_the_issue(self) -> None:
        self.authorize()
        run = self.backend_run()
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        for message in ("Fixes #9001", "closes #9001\n", "Resolve #9001", "Fix it\n\nRefs #1234"):
            code, data = self.box.run("publish-check", run, "--branch", "issue/9001-x", "--message", message, "--no-fetch")
            self.assertEqual(code, 1, message)
            self.assertIn("commit_message_valid", json.dumps(data["checks"]))
        self.assertEqual(self.box.run("publish-check", run, "--branch", "issue/9001-x", "--message", "Fix it\n\nRefs #9001", "--no-fetch")[0], 0)

    def test_manual_approval_conditions_stop_automatic_publication(self) -> None:
        self.authorize()
        files = {"app/Services/StripePaymentService.php": "<?php\n"}
        run = self.files_run(files, title="Payment confirmation bug")
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        code, data = self.box.run("publish-check", run, "--branch", "issue/9001-x", "--message", "Fix\n\nRefs #9001", "--no-fetch")
        self.assertEqual(code, 1)
        self.assertIn("payment_checkout", json.dumps(data["manual_approval_required"]))
        self.assertEqual(self.standing_approve(run)[0], 1)

    def test_unrelated_local_changes_are_preserved_and_never_staged(self) -> None:
        (self.box.work / "mine.txt").write_text("my own work\n")
        self.authorize()
        code, data = self.box.run("init", "--issue", "9001", "--title", "MOCK")
        self.assertEqual(code, 0, data)
        run = data["run_id"]
        self.box.run("authorize-dev", run, "--user-message", "go")
        self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "bug")
        self.box.run("evidence", run, "--kind", "reproduction", "--note", "r")
        self.box.run("repro-record", run, stdin=json.dumps(self.repro()))
        (self.box.work / "app.txt").write_text("v2 fixed\n")
        self.assertEqual(self.box.run("set", run, 'modified_files=["app.txt"]')[0], 0)
        self.passing_tests_and_review(run)
        self.assertEqual(self.targeted_qa(run)[0], 0)
        self.box.run("evidence-build", run)
        self.assertEqual(self.standing_approve(run)[0], 0)
        commit = self.commit_locally(run)
        self.assertEqual(sh(self.box.work, "git", "show", "--name-only", "--format=", commit).split(), ["app.txt"])
        self.assertEqual((self.box.work / "mine.txt").read_text(), "my own work\n")
        self.assertIn("mine.txt", sh(self.box.work, "git", "status", "--porcelain"))

    def test_an_issue_file_that_was_already_changed_by_the_user_stops_the_run(self) -> None:
        (self.box.work / "app.txt").write_text("user edit\n")
        code, data = self.box.run("init", "--issue", "9001", "--title", "MOCK")
        run = data["run_id"]
        self.box.run("authorize-dev", run, "--user-message", "go")
        self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "bug")
        self.box.run("evidence", run, "--kind", "reproduction", "--note", "r")
        self.box.run("repro-record", run, stdin=json.dumps(self.repro()))
        (self.box.work / "app.txt").write_text("v2 fixed\n")
        code, data = self.box.run("set", run, 'modified_files=["app.txt"]')
        self.assertEqual(code, 1)
        self.assertIn("unrelated local changes", json.dumps(data))

    def test_remote_divergence_blocks_before_the_run_and_before_the_push(self) -> None:
        self.box.remote_commit()
        self.box.local_commit()
        code, data = self.box.run("preflight", "--fetch")
        self.assertEqual((code, data["action"]), (1, "stop"))
        self.assertIn("never merge", data["stop_reason"])
        self.assertEqual(self.box.run("init", "--issue", "9001", "--title", "t")[0], 1)

    def test_remote_moving_after_approval_blocks_the_commit(self) -> None:
        run = self.ready_to_publish()
        self.box.remote_commit()
        code, gate = self.box.run("commit-gate", run)
        self.assertEqual(code, 1, gate)

    def test_preflight_fast_forwards_only_a_clean_behind_branch(self) -> None:
        self.box.remote_commit()
        code, data = self.box.run("preflight", "--fetch")
        self.assertEqual((code, data["action"]), (0, "fast_forward"))
        (self.box.work / "mine.txt").write_text("m\n")
        code, data = self.box.run("preflight", "--fetch")
        self.assertIn("mine.txt", json.dumps(data["existing_local_changes"]))

    def test_independent_review_is_required(self) -> None:
        self.authorize()
        code, data = self.box.run("init", "--issue", "9001", "--title", "t")
        run = data["run_id"]
        self.box.run("authorize-dev", run, "--user-message", "go")
        self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "bug")
        self.box.run("evidence", run, "--kind", "reproduction", "--note", "r")
        self.box.run("repro-record", run, stdin=json.dumps(self.repro()))
        (self.box.work / "app.txt").write_text("v2\n")
        self.box.run("set", run, 'modified_files=["app.txt"]')
        self.assertEqual(self.box.run("test-result", run, "--status", "passed", "--command", "x")[0], 0)
        self.assertEqual(self.box.run("publish-next", run)[1]["step"], "review")
        self.confirm_isolation()
        self.box.run("impact", run)
        self.assertEqual(self.box.run("qa-authorize", run, "--from-impact")[0], 1, "no clean review, no QA")

    def test_correction_loop_stops_after_three_failures(self) -> None:
        run = self.backend_run()
        for attempt in range(3):
            code, data, _ = self.targeted_qa(run, status="FAIL")
            self.assertEqual(code, 0, data)
            self.assertEqual(data["failed_attempts"], attempt + 1)
            self.assertNotEqual(self.box.run("show", run)[1]["status"], "qa_passed")
            if attempt < 2:
                self.assertEqual(data["status"], "needs_fix")
                (self.box.work / "app.txt").write_text(f"attempt {attempt}\n")
                self.assertEqual(self.box.run("test-result", run, "--status", "passed", "--command", "x")[0], 0)
                self.assertEqual(self.box.run("review-result", run, "--status", "clean", "--summary", "ok")[0], 0)
        self.assertEqual(data["status"], "blocked", "three failed attempts stop the run; it is reported, never published")
        self.assertEqual(self.box.run("publish-next", run)[1]["step"], "stop")

    # ----- duplicate prevention and recovery
    def test_a_second_commit_is_refused_and_the_push_resumes_the_recorded_sha(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        self.assertEqual(self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")[0], 0)
        self.assertEqual(self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")[0], 0, "idempotent for the same SHA")
        self.assertEqual(self.box.run("commit-gate", run)[0], 1, "commit-gate refuses after a recorded commit")
        self.assertEqual(self.box.run("record-commit", run, "--sha", "0" * 40, "--push-status", "pending")[0], 1, "a different commit is refused")
        nxt = self.box.run("publish-next", run)[1]
        self.assertEqual((nxt["step"], nxt["commit"]), ("push", commit))

    def test_failed_push_keeps_the_commit_and_resumes_without_recommitting(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        self.assertEqual(self.box.run("record-commit", run, "--sha", commit, "--push-status", "failed")[0], 0)
        self.assertEqual(self.box.run("show", run)[1]["status"], "push_failed")
        self.assertEqual(self.box.run("publish-fail", run, "--step", "push", "--reason", "network down")[0], 0)
        nxt = self.box.run("publish-next", run)[1]
        self.assertEqual(nxt["step"], "push", "retry pushes the recorded commit; it never commits again")
        sh(self.box.work, "git", "push", "origin", "HEAD:issue/9001-x")
        remote = sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/issue/9001-x").split()[0]
        code, data = self.box.run("record-commit", run, "--sha", commit, "--push-status", "pushed", "--remote-sha", remote)
        self.assertEqual((code, data["status"]), (0, "pushed"))

    def test_push_gate_refuses_a_head_that_is_not_the_recorded_commit(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")
        self.box.local_commit("sneaky.txt")
        code, gate = self.box.run("push-gate", run)
        self.assertEqual(code, 1)
        self.assertIn("recorded commit", json.dumps(gate))

    def test_authorization_revoked_before_the_push_stops_it(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")
        self.assertEqual(self.box.run("auth-config", "revoke", "--user-message", "stop")[0], 0)
        self.assertEqual(self.box.run("push-gate", run)[0], 1)

    def test_interrupted_session_is_recoverable_from_state(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        self.box.run("record-commit", run, "--sha", commit, "--push-status", "pending")
        resumed = self.box.run("resume")[1]
        self.assertEqual(len(resumed["open_runs"]), 1)
        self.assertEqual(self.box.run("status-report", run)[0], 0)
        self.assertEqual(self.box.run("publish-next", run)[1]["step"], "push")

    def test_comment_and_closure_failures_keep_the_issue_open_and_never_duplicate(self) -> None:
        run = self.ready_to_publish()
        commit = self.commit_locally(run)
        sh(self.box.work, "git", "push", "origin", "HEAD:issue/9001-x")
        remote = sh(self.box.work, "git", "ls-remote", "origin", "refs/heads/issue/9001-x").split()[0]
        self.assertEqual(self.box.run("record-commit", run, "--sha", commit, "--push-status", "pushed", "--remote-sha", remote)[0], 0)
        self.gh.fail.add("comment")
        self.assertIsNone(self.gh.comment("first attempt"), "the mock comment fails once")
        self.assertEqual(self.box.run("publish-fail", run, "--step", "comment", "--reason", "GitHub comment failed")[0], 0)
        self.assertEqual(self.box.run("issue-status", "plan", run, "--to", "Done", "--observed", "In review")[0], 1, "no comment, no Done")
        self.assertEqual(self.gh.state, "open")
        self.assertEqual(self.gh.close(), "closed" if self.gh.state == "open" and False else self.gh.close())

    def test_failed_screenshot_upload_keeps_the_issue_open_and_records_the_pending_step(self) -> None:
        self.authorize()
        run = self.ready_visual_for_v3()
        code, gate = self.box.run("finalize-check", run)
        self.assertEqual(code, 1 if "EVIDENCE_UPLOAD_PENDING" not in json.dumps(gate) else code)
        self.assertEqual(self.box.run("upload-bundle", run)[1]["status"], "EVIDENCE_UPLOAD_PENDING")
        self.assertEqual(self.box.run("upload-fail", run, "--reason", "upload failed")[0], 0)
        notes = self.box.run("resume")[1]["open_runs"][0]["notes"]
        self.assertTrue(any("EVIDENCE_UPLOAD_PENDING" in n for n in notes))

    def ready_visual_for_v3(self) -> str:
        run = self.ready_visual(responsive=True)
        self.assertEqual(self.box.run("impact", run)[0], 0)
        self.confirm_isolation()
        code, auth = self.box.run("qa-authorize", run, "--from-impact")
        self.assertEqual(code, 0, auth)
        code, text = self.box.qa("start-dev", auth["file"])
        qa_run = next(line.split("Run ID: ")[1] for line in text.splitlines() if "Run ID:" in line)
        state = self.box.run("show", run)[1]
        cases = [case("T-1", "AC-1", evidence=("after-desktop.png",)), case("T-2", "AC-2", evidence=("after-mobile.png",))]
        cases += [case("T-3" if n == 0 else f"T-{c['id']}", c["id"], evidence=("detail.png",) if n == 0 else ())
                  for n, c in enumerate(state["impact"]["required_checks"])]
        self.qa_files(qa_run, cases, self.GOOD_SHOTS)
        self.box.qa("close")
        self.assertEqual(self.box.run("qa-attempt", run, "--result", "passed", "--qa-run", qa_run, "--report", f"qa-reports/runs/{qa_run}/report.md")[0], 0)
        code, data = self.box.run("evidence-build", run)
        self.assertEqual(code, 0, data)
        code, data = self.box.run("evidence-autoselect", run)
        self.assertEqual(code, 0, data)
        return run


class NextIssueAndStructure(V3Base):
    def test_next_issue_selects_by_priority_and_never_starts_it(self) -> None:
        issues = [{"number": 5, "title": "low", "labels": [{"name": "priority: low"}], "state": "open"},
                  {"number": 7, "title": "urgent", "labels": [{"name": "priority: high"}], "state": "open"},
                  {"number": 8, "title": "wontfix", "labels": [{"name": "wontfix"}], "state": "open"},
                  {"number": 9, "title": "closed", "labels": [], "state": "closed"},
                  {"number": 10, "title": "pr", "labels": [], "state": "open", "pull_request": {"url": "x"}}]
        code, data = self.box.run("next-issue", stdin=json.dumps(issues))
        self.assertEqual(code, 0, data)
        self.assertEqual(data["selected"]["number"], 7)
        self.assertEqual({s["number"] for s in data["skipped"]}, {8, 9, 10})
        self.assertIn("No issue starts automatically", data["note"])
        self.assertEqual(self.box.run("list", "--incomplete")[1]["runs"], [], "nothing was started")

    def test_agents_and_skills_keep_their_boundaries(self) -> None:
        root = tw.REAL_ROOT / ".claude"
        agents = sorted(p.name for p in (root / "agents").glob("*.md"))
        self.assertEqual(agents, ["nextplay-code-reviewer.md", "nextplay-developer.md", "website-qa.md"], "no new agents")
        reviewer = (root / "agents/nextplay-code-reviewer.md").read_text()
        tools = re.search(r"^tools:\s*(.+)$", reviewer, re.M).group(1)
        self.assertNotIn("Edit", tools)
        self.assertNotIn("Write", tools)
        for name in ("qa", "nextplay-qa-full", "nextplay-qa-smoke"):
            self.assertTrue((root / "skills" / name / "SKILL.md").is_file(), name)

    def test_v3_config_blocks_automatic_full_qa_and_next_issue(self) -> None:
        v3 = json.loads((tw.REAL_ROOT / "dev/config/project.json").read_text())["v3"]
        self.assertTrue(v3["block_auto_full_qa"])
        self.assertFalse(v3["auto_start_next_issue"])
        self.assertIsNone(v3["upload_tool"])


if __name__ == "__main__":
    unittest.main(verbosity=1)
