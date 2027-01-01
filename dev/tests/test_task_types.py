#!/usr/bin/env python3
"""Mock tests for task classification, per-type evidence gates, plan/change approvals, QA scope recommendation
and the GitHub completion safeguards for every task type. Throw-away repositories only.

    python3 -I dev/tests/test_task_types.py
"""

from __future__ import annotations

import importlib.util
import json
import sys
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("test_workflow", HERE / "test_workflow.py")
tw = importlib.util.module_from_spec(_spec)
sys.modules["test_workflow"] = tw
_spec.loader.exec_module(tw)

PROJECT = json.loads((tw.REAL_ROOT / "dev/config/project.json").read_text())
ALL_TYPES = ["bug", "design", "ui_ux", "feature", "enhance", "backend", "api_integration", "performance", "security", "refactor", "database"]


class Classification(tw.Base):
    def classify(self, **issue: object) -> dict:
        code, data = self.box.run("classify", stdin=json.dumps(issue))
        self.assertEqual(code, 0, data)
        return data

    def test_all_eleven_types_are_configured(self) -> None:
        self.assertEqual(sorted(PROJECT["task_types"]), sorted(ALL_TYPES))
        for name, profile in PROJECT["task_types"].items():
            self.assertTrue(profile["qa"], name)
            self.assertTrue(any(scope == "regression" for scope, _, _ in profile["qa"]), f"{name} always gets regression QA")

    def test_labels_decide_confidently(self) -> None:
        for label, expected in (("bug", "bug"), ("feature", "feature"), ("enhancement", "enhance"), ("performance", "performance"),
                                ("security", "security"), ("refactor", "refactor"), ("database", "database"), ("backend", "backend"),
                                ("api", "api_integration"), ("design", "design"), ("ui/ux", "ui_ux")):
            data = self.classify(title="Something", labels=[{"name": label}], body="")
            self.assertEqual(data["type"], expected, label)
            self.assertFalse(data["needs_clarification"], label)

    def test_issue_type_and_keywords(self) -> None:
        self.assertEqual(self.classify(title="x", issue_type={"name": "Bug"}, body="")["type"], "bug")
        data = self.classify(title="Redesign the homepage from the Figma mockup", labels=[{"name": "design"}], body="")
        self.assertEqual(data["type"], "design")

    def test_uncertain_issue_asks_for_clarification(self) -> None:
        self.assertTrue(self.classify(title="Homepage", labels=[], body="Something about it")["needs_clarification"])
        mixed = self.classify(title="Add new feature and fix bug", labels=[{"name": "bug"}, {"name": "feature"}], body="")
        self.assertTrue(mixed["needs_clarification"])
        self.assertGreaterEqual(len(mixed["candidates"]), 2)

    def test_type_requires_user_confirmation_and_locks_after_implementation(self) -> None:
        code, data = self.box.run("init", "--issue", "9001", "--title", "t")
        run = data["run_id"]
        self.assertEqual(self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", " ")[0], 1)
        self.assertEqual(self.box.run("set-type", run, "--type", "nonsense", "--confirmed-by-user", "x")[0], 1)
        self.assertNotEqual(self.box.run("set", run, "task_type=feature")[0], 0, "cannot be forged through set")
        self.assertIsNone(self.box.run("show", run)[1]["task_type"])
        self.assertEqual(self.box.run("set-type", run, "--type", "bug", "--confirmed-by-user", "yes")[0], 0)
        self.box.run("authorize-dev", run, "--user-message", "go")
        self.box.run("evidence", run, "--kind", "reproduction", "--note", "r")
        self.implement(run)
        self.assertEqual(self.box.run("set-type", run, "--type", "feature", "--confirmed-by-user", "x")[0], 1)


class Gates(tw.Base):
    def new_run(self, kind: str) -> str:
        code, data = self.box.run("init", "--issue", "9001", "--title", f"{kind} task")
        run = data["run_id"]
        self.assertEqual(self.box.run("set-type", run, "--type", kind, "--confirmed-by-user", f"yes {kind}")[0], 0)
        self.assertEqual(self.box.run("authorize-dev", run, "--user-message", "go")[0], 0)
        return run

    def gate(self, run: str, *files: str) -> tuple[int, dict]:
        return self.box.run("implement-gate", run, *files)

    def ev(self, run: str, kind: str, *paths: str) -> int:
        args: list[str] = ["evidence", run, "--kind", kind, "--note", f"{kind} documented"]
        for path in paths:
            args += ["--path", path]
        return self.box.run(*args)[0]

    def plan(self, run: str) -> None:
        self.assertEqual(self.box.run("plan-approve", run, "--summary", "plan", "--user-message", "approved")[0], 0)

    # ----- bug
    def test_bug_needs_reproduction_but_not_plan_approval(self) -> None:
        run = self.new_run("bug")
        self.assertEqual(self.gate(run)[0], 1)
        self.assertEqual(self.ev(run, "reproduction"), 0)
        self.assertEqual(self.gate(run)[0], 0)

    # ----- new design
    def test_design_needs_reference_sections_system_components_and_plan(self) -> None:
        run = self.new_run("design")
        problems = self.gate(run)[1]["problems"]
        for needed in ("design_reference", "authorized_sections", "design_system_analysis", "reusable_components", "implementation plan"):
            self.assertTrue(any(needed in p for p in problems), needed)
        self.assertEqual(self.ev(run, "design_reference"), 1, "a reference needs real files; the design is never invented")
        self.assertEqual(self.ev(run, "design_reference", "docs/missing-reference.png"), 1, "missing or inaccessible reference is refused")
        (self.box.work / "docs").mkdir()
        (self.box.work / "docs/reference.png").write_bytes(b"png")
        self.assertEqual(self.ev(run, "design_reference", "docs/reference.png"), 0)
        self.assertEqual(self.ev(run, "design_reference", ".env"), 1, "secrets can never be evidence")
        for kind in ("authorized_sections", "design_system_analysis", "reusable_components"):
            self.assertEqual(self.ev(run, kind), 0)
        self.assertEqual(self.gate(run)[0], 1, "still needs the user's plan approval")
        self.plan(run)
        self.assertEqual(self.gate(run)[0], 0)

    def test_design_cannot_be_approved_without_comparison_and_screenshots(self) -> None:
        run = self.new_run("design")
        (self.box.work / "ref.png").write_bytes(b"png")
        for kind in ("authorized_sections", "design_system_analysis", "reusable_components"):
            self.ev(run, kind)
        self.ev(run, "design_reference", "ref.png")
        self.plan(run)
        self.implement(run)
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "multi-module", "--modules", "UI,RESP", "--user-decision", "go")[0], 1,
                         "responsive check is missing")
        self.ev(run, "responsive_check")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "multi-module", "--modules", "UI,RESP", "--user-decision", "go")[0], 0)
        profile = self.box.run("profile", run)[1]
        self.assertEqual(sorted(profile["missing_before_approval"]), ["missing evidence: reference_comparison", "missing evidence: screenshot_evidence"])
        self.assertEqual(self.approve(run)[0], 1, "approval needs the reference comparison and screenshot evidence")
        self.ev(run, "reference_comparison")
        self.ev(run, "screenshot_evidence")
        self.assertEqual(self.box.run("profile", run)[1]["missing_before_approval"], [])

    # ----- new feature
    def test_feature_needs_architecture_criteria_validation_plan_and_checklist(self) -> None:
        run = self.new_run("feature")
        self.assertNotIn("reproduction", json.dumps(self.gate(run)[1]), "no defect reproduction for a genuinely new feature")
        for kind in ("architecture_analysis", "acceptance_criteria", "validation_authorization_plan"):
            self.assertEqual(self.gate(run)[0], 1)
            self.ev(run, kind)
        self.plan(run)
        self.assertEqual(self.gate(run)[0], 0)
        self.implement(run)
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "CART", "--user-decision", "go")[0], 1)
        self.ev(run, "failure_and_edge_case_tests")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "CART", "--user-decision", "go")[0], 1,
                         "QA checklist not extended")
        self.ev(run, "qa_checklist_extension")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "CART", "--user-decision", "go")[0], 0)

    def test_significant_changes_need_explicit_approval(self) -> None:
        run = self.new_run("feature")
        for kind in ("architecture_analysis", "acceptance_criteria", "validation_authorization_plan"):
            self.ev(run, kind)
        self.plan(run)
        code, data = self.gate(run, "database/migrations/2026_01_01_add_x.php", "composer.json", "app/Services/X.php")
        self.assertEqual(code, 1)
        self.assertTrue(any("schema" in p for p in data["problems"]))
        self.assertTrue(any("dependency" in p for p in data["problems"]))
        self.assertEqual(self.box.run("change-approval", run, "--kind", "schema", "--description", "add table; rollback drops it", "--user-message", " ")[0], 1)
        self.assertEqual(self.box.run("change-approval", run, "--kind", "schema", "--description", "add table; rollback drops it", "--user-message", "approved")[0], 0)
        data = self.gate(run, "database/migrations/2026_01_01_add_x.php", "composer.json")[1]
        self.assertEqual(len(data["problems"]), 1)
        self.box.run("change-approval", run, "--kind", "dependency", "--description", "add pkg", "--user-message", "approved")
        self.assertEqual(self.gate(run, "database/migrations/2026_01_01_add_x.php", "composer.json")[0], 0)
        (self.box.work / "database/migrations").mkdir(parents=True)
        self.assertEqual(self.box.run("set", run, 'modified_files=["app.txt"]')[0], 0)

    def test_modified_files_cannot_include_unapproved_migration(self) -> None:
        run = self.new_run("database")
        for kind in ("architecture_analysis", "rollback_plan", "isolated_database_confirmation"):
            self.ev(run, kind)
        self.plan(run)
        self.assertEqual(self.box.run("set", run, 'modified_files=["database/migrations/x.php"]')[0], 1)

    # ----- enhancement
    def test_enhancement_needs_current_behaviour_and_compatibility(self) -> None:
        run = self.new_run("enhance")
        self.assertEqual(self.gate(run)[0], 1)
        self.ev(run, "current_behaviour")
        self.ev(run, "backward_compatibility")
        self.assertEqual(self.gate(run)[0], 0, "enhancements need no separate plan approval")

    # ----- performance
    def test_performance_claims_need_comparable_measurements(self) -> None:
        run = self.new_run("performance")
        self.assertEqual(self.gate(run)[0], 1, "baseline required first")
        measure = lambda phase, value, cond="Chrome desktop, warm cache": self.box.run(
            "measure", run, "--phase", phase, "--metric", "LCP", "--value", str(value), "--unit", "ms", "--direction", "lower", "--conditions", cond)
        self.assertEqual(self.box.run("measure", run, "--phase", "before", "--metric", "LCP", "--value", "3200", "--unit", "ms",
                                      "--direction", "lower", "--conditions", " ")[0], 1)
        self.assertEqual(measure("before", 3200)[0], 0)
        self.assertEqual(self.gate(run)[0], 0)
        self.implement(run)
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "PERF", "--user-decision", "go")[0], 1, "no after measurement")
        code, data = measure("after", 1800, "Firefox mobile, cold cache")
        self.assertEqual(data["summary"][0]["verdict"].startswith("not comparable"), True)
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "PERF", "--user-decision", "go")[0], 1)
        code, data = measure("after", 1800)
        self.assertEqual(data["summary"][0]["verdict"], "improved")
        self.assertEqual(self.box.run("qa-authorize", run, "--scope", "module", "--modules", "PERF", "--user-decision", "go")[0], 0)

    def test_regression_is_reported_as_regressed(self) -> None:
        run = self.new_run("performance")
        self.box.run("measure", run, "--phase", "before", "--metric", "TTFB", "--value", "100", "--unit", "ms", "--direction", "lower", "--conditions", "c")
        code, data = self.box.run("measure", run, "--phase", "after", "--metric", "TTFB", "--value", "150", "--unit", "ms", "--direction", "lower", "--conditions", "c")
        self.assertEqual(data["summary"][0]["verdict"], "regressed")

    # ----- other types
    def test_remaining_types_require_their_evidence_and_plan(self) -> None:
        expected = {"backend": ["architecture_analysis", "validation_authorization_plan"],
                    "api_integration": ["architecture_analysis", "sandbox_confirmation", "rollback_plan"],
                    "security": ["threat_analysis"], "refactor": ["behaviour_baseline_tests", "architecture_analysis"],
                    "database": ["architecture_analysis", "rollback_plan", "isolated_database_confirmation"],
                    "ui_ux": ["authorized_sections", "current_behaviour", "design_system_analysis"]}
        for kind, kinds in expected.items():
            run = self.new_run(kind)
            problems = self.gate(run)[1]["problems"]
            for needed in kinds:
                self.assertTrue(any(needed in p for p in problems), f"{kind}: {needed}")
            self.assertTrue(any("implementation plan" in p for p in problems), kind)
            self.box.run("cancel", run, "--reason", "next")

    def test_untyped_run_cannot_implement(self) -> None:
        code, data = self.box.run("init", "--issue", "9001", "--title", "t")
        self.box.run("authorize-dev", data["run_id"], "--user-message", "go")
        self.assertEqual(self.gate(data["run_id"])[0], 1)

    # ----- QA scope recommendation
    def recommend(self, kind: str, *files: str) -> dict:
        run = self.new_run(kind)
        state_file = self.box.work / f"dev-reports/runs/{run}/state.json"
        state = json.loads(state_file.read_text())
        state["modified_files"] = list(files)
        state_file.write_text(json.dumps(state))
        code, data = self.box.run("qa-recommend", run)
        self.assertEqual(code, 0, data)
        self.box.run("cancel", run, "--reason", "done")
        return data

    def test_qa_recommendation_per_task_type(self) -> None:
        design = self.recommend("design", "resources/views/storefront/home.blade.php")
        self.assertEqual([p["scope"] for p in design["plan"]][:2], ["multi-module", "regression"])
        self.assertEqual(design["plan"][0]["modules"], ["UI", "RESP"])
        feature = self.recommend("feature", "app/Http/Controllers/Storefront/CartController.php")
        self.assertEqual(feature["plan"][0]["scope"], "module")
        self.assertEqual(feature["plan"][0]["modules"], ["CART"])
        perf = self.recommend("performance", "app/Services/X.php")
        self.assertEqual(perf["plan"][0]["modules"], ["PERF"])
        security = self.recommend("security", "app/Services/Auth/X.php")
        self.assertEqual(security["plan"][0]["modules"], ["SEC", "RBAC"])
        api = self.recommend("api_integration", "routes/api.php")
        self.assertEqual(api["plan"][0]["modules"], ["API", "DB"])
        bug = self.recommend("bug", "app/Services/X.php")
        self.assertEqual([p["scope"] for p in bug["plan"]], ["issue", "regression"])

    def test_shared_code_never_adds_full_qa_to_a_development_run(self) -> None:
        data = self.recommend("enhance", "resources/views/layouts/app.blade.php")
        self.assertNotIn("full", [p["scope"] for p in data["plan"]], "V3: full website QA is only ever run on request")
        self.assertIn("/nextplay-qa-full", data["full_qa_note"])
        self.assertIn("qa-plan", data["suggested_qa_plan_command"])

    # ----- end to end completion for a non-bug type
    def test_feature_follows_the_same_completion_safeguards(self) -> None:
        run = self.new_run("feature")
        for kind in ("architecture_analysis", "acceptance_criteria", "validation_authorization_plan", "failure_and_edge_case_tests", "qa_checklist_extension"):
            self.ev(run, kind)
        self.plan(run)
        self.implement(run)
        self.passing_tests_and_review(run)
        self.assertEqual(self.box.run("qa-plan", run, "--scopes", "module,issue")[0], 0)
        self.qa_pass(run, "module", "CART")
        self.qa_pass(run, "issue")
        self.assertEqual(self.box.run("show", run)[1]["status"], "qa_passed")
        self.assertEqual(self.approve(run)[0], 1, "V2: a baseline record (here: the missing functionality) is required")
        feature = self.repro(mode="new_feature", urls=[], browser="", viewport="")
        self.assertEqual(self.box.run("repro-record", run, stdin=json.dumps(feature))[0], 0)
        self.assertEqual(self.approve(run)[0], 0)
        self.assertEqual(self.box.run("finalize-check", run)[0], 1, "nothing is Done before a verified push")
        self.assertEqual(self.box.run("issue-status", "plan", run, "--to", "Done", "--observed", "In review")[0], 1)

    def test_quote_of_missing_type_blocks_qa(self) -> None:
        self.assertIn("task_types", PROJECT)
        self.assertEqual(set(PROJECT["evidence_kinds"]) - set(sum([t[k] for t in PROJECT["task_types"].values() for k in ("before_implementation", "before_qa", "before_approval")], [])), set())


class Skills(unittest.TestCase):
    NEW = ("nextplay-dev-bug", "nextplay-dev-design", "nextplay-dev-feature", "nextplay-dev-enhance", "nextplay-dev-optimize")

    def test_new_skills_are_manual_and_reuse_the_orchestrator(self) -> None:
        for name in self.NEW:
            text = (tw.REAL_ROOT / f".claude/skills/{name}/SKILL.md").read_text()
            front = text.split("---")[1]
            self.assertIn(f"name: {name}\n", front)
            self.assertIn("disable-model-invocation: true", front)
            self.assertIn("/nextplay-dev", text, "reuses the central orchestrator")
            self.assertNotIn("Bash(git push", front)
            self.assertNotIn("Bash(git commit", front)

    def test_no_new_agents_were_added(self) -> None:
        names = sorted(p.name for p in (tw.REAL_ROOT / ".claude/agents").glob("*.md"))
        self.assertEqual(names, ["nextplay-code-reviewer.md", "nextplay-developer.md", "website-qa.md"])


if __name__ == "__main__":
    unittest.main(verbosity=2)
