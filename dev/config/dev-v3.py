#!/usr/bin/env python3
"""V3 extension for dev/config/dev-run.py: automatic issue resolution with targeted QA and standing-authorization publication.

Loaded by dev-run.py (never run directly), after dev-v2.py. It adds, without touching application code:

  auth-config show|check|set|revoke   The ONE-TIME standing publication authorization (repository, branches, commit, push,
                                      comment, closure, manual-approval conditions). Sealed, expiring, revocable.
  preflight [--fetch]                 Safe-synchronization verdict and what the orchestrator may do next.
  next-issue                          Rank eligible issues from a JSON list on stdin (never starts one).
  impact RUN                          Issue-based impact analysis -> targeted QA plan (never full website QA).
  evidence-autoselect RUN             Pick the 1-6 screenshots for the comment deterministically.
  publish-check RUN --branch B --message M   Every pre-publication verification, read-only.
  push-gate RUN                       Re-check authorization and remote before pushing an already recorded commit.
  publish-next RUN                    The single next publication step, derived from state (resume without repeating anything).
  publish-fail RUN --step S --reason R       Record a failed publication step (push, upload, comment, close); nothing else changes.
  status-report [RUN]                 Read-only progress report for /nextplay-dev-status.

Hooks used by the core: approve --standing, qa-authorize --from-impact, commit/record-commit duplicate prevention,
case_problems (required targeted checks), resume notes. Nothing here writes to GitHub, commits, pushes or edits application files.
"""

from __future__ import annotations

import datetime as dt
import fnmatch
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

H = None  # the host module (dev-run.py), bound at load time

BRANCH_PATTERN = re.compile(r"^[\w.-]+(/[\w.-]+)*(/\*)?$")


def bind(host) -> None:
    global H
    H = host


def cfg() -> dict:
    return H.CONFIG.get("v3", {})


def enabled() -> bool:
    return bool(cfg().get("enabled"))


def sha_text(text: str) -> str:
    return hashlib.sha256(text.encode()).hexdigest()


def canon(data: object) -> str:
    return json.dumps(data, sort_keys=True, separators=(",", ":"))


def parse_time(text: str) -> dt.datetime:
    return dt.datetime.fromisoformat(text)


def utcnow() -> dt.datetime:
    return dt.datetime.now(dt.timezone.utc)


def stamp(moment: dt.datetime) -> str:
    return moment.strftime("%Y-%m-%dT%H:%M:%S+00:00")


# ------------------------------------------------------------ standing authorization

def auth_file() -> Path:
    return H.ROOT / cfg()["authorization_file"]


def seal_of(data: dict) -> str:
    return sha_text(canon({k: v for k, v in data.items() if k != "seal"}))


def load_auth() -> tuple[dict | None, list[str]]:
    """Returns (authorization, problems). problems empty means the authorization may be used now."""
    path = auth_file()
    if not path.is_file():
        return None, ["no standing publication authorization is configured; the user sets it once with /nextplay-dev-config"]
    try:
        data = json.loads(path.read_text())
    except ValueError:
        return None, ["the standing authorization file is unreadable"]
    problems = []
    if data.get("seal") != seal_of(data):
        problems.append("the standing authorization was changed outside /nextplay-dev-config (seal mismatch); it is not trusted")
    if data.get("revoked"):
        problems.append("the standing authorization was revoked")
    if str(data.get("repository", "")).lower() != H.SLUG.lower():
        problems.append(f"the standing authorization is for another repository; only {H.SLUG} is allowed")
    try:
        if parse_time(data["expires_at"]) <= utcnow():
            problems.append("the standing authorization has expired; renew it with /nextplay-dev-config")
    except (KeyError, ValueError):
        problems.append("the standing authorization has no valid expiry")
    return data, problems


def branch_allowed(auth: dict, branch: str) -> bool:
    default = H.CONFIG["git"]["default_branch"]
    if branch == default:
        return bool(auth.get("allow_main")) and default in auth.get("destination_branches", [])
    return any(fnmatch.fnmatchcase(branch, pattern) for pattern in auth.get("destination_branches", []) if pattern != default)


def history(entry: dict) -> None:
    path = auth_file().with_name("standing-authorization.history.jsonl")
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("a") as handle:
        handle.write(json.dumps(entry) + "\n")


def write_auth(data: dict) -> None:
    data["seal"] = seal_of(data)
    path = auth_file()
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, indent=2) + "\n")
    path.chmod(0o600)


def public_view(data: dict | None) -> dict | None:
    if not data:
        return None
    return {k: v for k, v in data.items() if k not in ("seal",)}


def cmd_auth_config(args) -> None:
    if not enabled():
        H.out({"ok": False, "error": "V3 is disabled in project.json"}, 1)
    data, problems = load_auth()
    if args.action in ("show", "check"):
        H.out({"ok": not problems, "configured": data is not None, "usable": not problems, "problems": problems,
               "authorization": public_view(data), "conditions_available": list(cfg()["manual_conditions"]),
               "note": "Not configured or not usable: every publication step waits for the user." if problems else "Usable."},
              0 if (args.action == "show" or not problems) else 1)
    if args.action == "revoke":
        if data is None:
            H.out({"ok": False, "error": "nothing to revoke"}, 1)
        data.update(revoked=True, revoked_at=H.now(), revoked_reason=args.user_message or "")
        write_auth(data)
        history({"at": H.now(), "event": "revoked", "id": data.get("id"), "reason": args.user_message})
        H.out({"ok": True, "note": "Automatic publication is off. Commits, pushes, comments and closure wait for the user again."})
    # set
    issues = []
    if not (args.user_message or "").strip():
        issues.append("the user's own words authorizing this configuration are required (--user-message)")
    if args.repository and args.repository.lower() != H.SLUG.lower():
        issues.append(f"only {H.SLUG} can be authorized")
    branches = [b for b in (args.branches or "").split(",") if b]
    default = H.CONFIG["git"]["default_branch"]
    if not branches:
        issues.append("at least one destination branch (or issue/* style pattern) is required (--branches)")
    for branch in branches:
        if not BRANCH_PATTERN.match(branch) or ".." in branch or branch in ("*", "/*"):
            issues.append(f"invalid branch or pattern: {branch}")
    if default in branches and not (args.allow_main and (args.main_acknowledgement or "").strip()):
        issues.append(f"{default} can be authorized only with --allow-main and --main-acknowledgement (the user's words acknowledging that a push "
                      f"to {default} may trigger deployment or other production side effects)")
    if args.allow_main and default not in branches:
        issues.append(f"--allow-main given but {default} is not in --branches")
    if args.auto_push and not args.auto_commit:
        issues.append("automatic push needs automatic commit")
    if args.auto_comment and not args.auto_push:
        issues.append("the completion comment reports a verified push: automatic comment needs automatic push")
    if args.auto_close and not (args.auto_comment and args.auto_push):
        issues.append("automatic closure needs automatic push and automatic comment")
    catalogue = cfg()["manual_conditions"]
    chosen = [c for c in (args.manual_conditions if args.manual_conditions is not None else ",".join(catalogue)).split(",") if c]
    unknown = [c for c in chosen if c not in catalogue]
    if unknown:
        issues.append(f"unknown manual-approval conditions: {unknown}; available: {list(catalogue)}")
    days = args.days or cfg()["authorization_default_days"]
    if not 1 <= days <= 365:
        issues.append("--days must be between 1 and 365")
    if issues:
        H.out({"ok": False, "problems": issues}, 1)
    moment = utcnow()
    record = {"id": "AUTH-" + moment.strftime("%Y%m%d-%H%M%S"), "repository": H.SLUG, "destination_branches": branches,
              "allow_main": bool(args.allow_main), "main_acknowledgement": args.main_acknowledgement or None,
              "auto_commit": bool(args.auto_commit), "auto_push": bool(args.auto_push), "auto_comment": bool(args.auto_comment),
              "auto_close": bool(args.auto_close), "close_on_feature_branch": bool(args.close_on_feature_branch),
              "manual_approval_conditions": chosen, "configured_at": H.now(), "expires_at": stamp(moment + dt.timedelta(days=days)),
              "user_message": args.user_message, "revoked": False}
    write_auth(record)
    history({"at": H.now(), "event": "configured", "id": record["id"], "branches": branches, "allow_main": record["allow_main"]})
    H.out({"ok": True, "authorization": public_view(record),
           "note": "Stored locally in dev-reports/ (git-ignored, never committed). Sealed: editing the file by hand invalidates it."})


# ------------------------------------------------------------ helpers on a run

def changed_files_now() -> tuple[list[str], list[str]]:
    report = H.sync_check(fetch=False)
    return report.get("tracked_changes", []), report.get("untracked_files", [])


def files_sha(state: dict) -> str:
    return sha_text("\n".join(sorted(state["modified_files"])))


def overlap_problems(state: dict, files: list[str]) -> list[str]:
    """Files the user had already changed before the run cannot also be the issue's files: the two cannot be separated."""
    if not enabled():
        return []
    before = set(state["baseline"].get("pre_existing_changes", []))
    clash = sorted(set(files) & before)
    return [f"unrelated local changes overlap the issue's files and cannot be separated or committed automatically: {', '.join(clash)}"] if clash else []


def unrecorded_changes(state: dict) -> list[str]:
    tracked, untracked = changed_files_now()
    known = set(state["baseline"].get("pre_existing_changes", [])) | set(state["modified_files"])
    skip = tuple(H.EXCLUDED_FROM_FINGERPRINT)
    return sorted(name for name in tracked + untracked if name not in known and not name.startswith(skip))


def manual_triggers(state: dict, files: list[str], auth: dict) -> dict[str, list[str]]:
    catalogue = cfg()["manual_conditions"]
    found: dict[str, list[str]] = {}
    impact = state.get("impact") or {}
    for name in auth.get("manual_approval_conditions", []):
        rule = catalogue.get(name)
        if not rule:
            continue
        hits: list[str] = []
        if "path" in rule:
            pattern = re.compile(rule["path"])
            hits = [f for f in files if pattern.search(f)]
        if rule.get("task_types") and state.get("task_type") in rule["task_types"]:
            hits.append(f"task type {state['task_type']}")
        if rule.get("max_files") and len(files) > rule["max_files"]:
            hits.append(f"{len(files)} files changed (limit {rule['max_files']})")
        if rule.get("risk") and impact.get("risk") == rule["risk"]:
            hits.append("impact analysis: high risk: " + "; ".join(impact.get("risk_reasons", [])[:3]))
        if hits:
            found[name] = hits
    return found


def remote_compatible(branch: str, fetch: bool) -> tuple[bool, str]:
    if fetch:
        fetched = subprocess.run(["git", "fetch", H.REMOTE], cwd=H.ROOT, capture_output=True, text=True, timeout=300)
        if fetched.returncode != 0:
            return False, "git fetch failed"
    remote = H.git("rev-parse", f"{H.REMOTE}/{branch}", check=False)
    if not remote:
        return True, f"{branch} does not exist on the remote yet (push creates it)"
    ancestor = subprocess.run(["git", "merge-base", "--is-ancestor", remote, "HEAD"], cwd=H.ROOT, capture_output=True).returncode == 0
    return ancestor, (f"{branch} on the remote is contained in HEAD: the push is a fast-forward" if ancestor
                      else f"remote {branch} has commits HEAD does not contain (diverged or moved): re-synchronize, re-test and re-run QA")


def message_problems(state: dict, message: str) -> list[str]:
    problems = []
    number = state["issue"]["number"]
    if not re.search(rf"#{number}\b", message or ""):
        problems.append(f"the commit message must reference the issue (#{number})")
    if re.search(cfg()["closing_keyword_pattern"], message or "", re.I):
        problems.append("the commit message contains an issue-closing keyword; the issue is closed only after the completion comment is verified")
    return problems


def publish_checks(state: dict, branch: str, message: str, fetch: bool = True) -> dict:
    """Every verification required before an automatic commit and push. Read-only."""
    checks: dict[str, bool] = {}
    problems: list[str] = []

    def record(name: str, ok: bool, why: str = "") -> None:
        checks[name] = ok
        if not ok:
            problems.append(why or name)

    tests = state["tests"][-1] if state["tests"] else None
    record("development_tests_passed", bool(tests and tests["status"] == "passed"), "the latest automated test result is not passed")
    review = state["review"][-1] if state["review"] else None
    record("independent_review_passed", bool(review and review["status"] == "clean"), "the latest independent code review is not clean")
    verified = state["qa"].get("verified_fingerprint")
    record("targeted_qa_passed", state["status"] in ("qa_passed", "approved") and bool(verified),
           f"targeted QA has not passed (run status: {state['status']})")
    attempt = H.V2.last_pass(state)
    cover = case_problems(state, attempt["qa_run"]) if attempt else ["no passed QA run"]
    record("required_checks_and_regression_passed", not cover, "required targeted checks or regression checks are not all passed: " + "; ".join(cover[:4]))
    evidence = H.V2.evidence_problems(state) if state.get("evidence_manifest") else ["no evidence manifest: run evidence-build"]
    selection_missing = H.V2.visual(state) and not state.get("evidence_selection")
    record("evidence_exists", not evidence and not selection_missing,
           "required evidence is missing or invalid: " + "; ".join(evidence[:3] + (["no screenshots selected"] if selection_missing else [])))
    record("implementation_unchanged_since_verification", bool(verified) and verified == H.fingerprint(),
           "the implementation changed after it was verified; QA must run again")
    compatible, note = remote_compatible(branch, fetch)
    record("remote_branch_compatible", compatible, note)
    stray = unrecorded_changes(state)
    record("only_issue_files_will_be_staged", not stray and not overlap_problems(state, state["modified_files"]),
           "files changed that are not recorded for this issue or overlap earlier local changes: " +
           ", ".join(stray[:5] + overlap_problems(state, state["modified_files"])))
    patterns = [re.compile(p) for p in H.CONFIG["never_stage"]]
    protected = [f for f in state["modified_files"] if any(p.search(f) for p in patterns)]
    record("no_protected_files", not protected, f"protected files cannot be staged: {', '.join(protected)}")
    msg = message_problems(state, message)
    record("commit_message_valid", not msg, "; ".join(msg))
    auth, auth_problems = load_auth()
    record("standing_authorization_valid", auth is not None and not auth_problems, "; ".join(auth_problems))
    manual: dict[str, list[str]] = {}
    if auth is not None and not auth_problems:
        record("destination_branch_authorized", branch_allowed(auth, branch),
               f"the standing authorization does not cover pushing to '{branch}' (authorized: {auth['destination_branches']})")
        record("automatic_commit_and_push_authorized", bool(auth["auto_commit"] and auth["auto_push"]),
               "the standing authorization does not include automatic commit and push")
        manual = manual_triggers(state, state["modified_files"], auth)
        record("no_manual_approval_condition", not manual,
               "manual approval is required: " + "; ".join(f"{k} ({', '.join(v[:2])})" for k, v in manual.items()))
    return {"ok": not problems, "checks": checks, "problems": problems, "manual_approval_required": manual, "auth": auth}


def cmd_publish_check(args) -> None:
    state = H.load(args.run)
    result = publish_checks(state, args.branch, args.message, fetch=not args.no_fetch)
    result.pop("auth")
    result["next"] = "approve <run> --decision approved --standing --message <m> --branch <b> (it re-runs these checks)" if result["ok"] \
        else "Do not commit. Fix the problems; if manual approval is required use /nextplay-dev-commit; otherwise stop and report."
    H.out(result, 0 if result["ok"] else 1)


def approve_standing(state: dict, args) -> dict:
    """Used by `approve --standing`. Fills the approval arguments from the standing authorization, or exits with the problems."""
    if not enabled():
        H.out({"ok": False, "error": "V3 is disabled"}, 1)
    result = publish_checks(state, args.branch, args.message, fetch=True)
    if not result["ok"]:
        H.out({"ok": False, "error": "this publication is not covered by the standing authorization", "problems": result["problems"],
               "manual_approval_required": result["manual_approval_required"]}, 1)
    auth = result["auth"]
    built = H.V2.build_dashboard(state, args.message, args.branch)
    if built["problems"]:
        H.out({"ok": False, "error": "the evidence dashboard is incomplete", "problems": built["problems"]}, 1)
    default = H.CONFIG["git"]["default_branch"]
    args.dashboard_sha = built["sha"]
    args.issue = state["issue"]["number"]
    args.close_issue = bool(auth["auto_close"])
    args.completion_branch = default
    args.allow_feature_close = bool(auth.get("close_on_feature_branch"))
    args.allow_main = args.branch == default
    return auth


def approval_extra(auth: dict | None) -> dict:
    if not auth:
        return {"source": "user"}
    return {"source": "standing_authorization", "authorization": {"id": auth["id"], "seal": auth["seal"], "auto_comment": auth["auto_comment"]}}


def commit_problems(state: dict) -> list[str]:
    """Extra commit-gate checks: duplicate prevention and re-validation of the standing authorization."""
    problems = []
    if state.get("commit"):
        problems.append(f"a commit is already recorded for this run ({state['commit']['sha'][:12]}); never commit twice: push the recorded commit (publish-next)")
    approval = state.get("approval") or {}
    if approval.get("source") == "standing_authorization":
        auth, found = load_auth()
        problems += found
        recorded = approval.get("authorization") or {}
        if auth is not None and not found:
            if auth["seal"] != recorded.get("seal"):
                problems.append("the standing authorization changed since this approval; re-run approve --standing")
            branch = approval.get("destination_branch", "")
            if not branch_allowed(auth, branch):
                problems.append(f"the standing authorization no longer covers '{branch}'")
            if manual_triggers(state, state["modified_files"], auth):
                problems.append("a manual-approval condition now applies")
    return problems


def cmd_push_gate(args) -> None:
    state = H.load(args.run)
    problems = []
    commit = state.get("commit") or {}
    approval = state.get("approval") or {}
    branch = approval.get("destination_branch", "")
    if not commit.get("sha"):
        problems.append("no commit is recorded for this run")
    elif H.git("rev-parse", "HEAD") != commit["sha"]:
        problems.append("HEAD is not the recorded commit; never push anything else")
    if approval.get("decision") != "approved":
        problems.append("no recorded approval")
    if approval.get("source") == "standing_authorization":
        auth, found = load_auth()
        problems += found
        if auth is not None and not found:
            if auth["seal"] != (approval.get("authorization") or {}).get("seal"):
                problems.append("the standing authorization changed since approval")
            if not (auth["auto_push"] and branch_allowed(auth, branch)):
                problems.append("the standing authorization no longer allows this push")
    if branch:
        ok, note = remote_compatible(branch, fetch=True)
        if not ok:
            problems.append(note)
    out = {"ok": not problems, "problems": problems, "push_command": f"git push origin HEAD:{branch}" if branch else None,
           "note": "Never force-push. If the push is rejected, run publish-fail --step push and stop."}
    H.out(out, 0 if not problems else 1)


# ------------------------------------------------------------ impact analysis and targeted QA

def issue_text(state: dict) -> str:
    issue = state["issue"]
    return " ".join([issue.get("title") or "", " ".join(issue.get("acceptance_criteria") or []),
                     " ".join(str(l.get("name") if isinstance(l, dict) else l) for l in issue.get("labels") or [])]).lower()


def derive(files: list[str]) -> dict[str, list[str]]:
    found: dict[str, list[str]] = {"models": [], "services": [], "apis": [], "controllers": []}
    for name in files:
        if match := re.match(r"^app/Models/(.+)\.php$", name):
            found["models"].append(match.group(1))
        if match := re.match(r"^app/Services/(.+)\.php$", name):
            found["services"].append(match.group(1))
        if name.startswith("routes/"):
            found["apis"].append(name)
        if match := re.match(r"^app/Http/Controllers/(.+)\.php$", name):
            found["controllers"].append(match.group(1))
            found["apis"].append(f"routes handled by {match.group(1)}")
    return found


def compute_impact(state: dict) -> dict:
    files = sorted(state["modified_files"])
    text = issue_text(state)
    matched, areas = [], {k: [] for k in ("pages", "shared_components", "apis", "models", "services", "business_processes", "authorization")}

    def add(key: str, values) -> None:
        for value in values or []:
            if value not in areas[key]:
                areas[key].append(value)

    risk, reasons, checks, responsive = "normal", [], [], False
    for rule in cfg()["impact_rules"]:
        hits = [f for f in files if re.search(rule["path"], f)] if rule.get("path") else []
        word = [w for w in rule.get("words", []) if re.search(r"\b" + re.escape(w), text)]
        if not (hits or word):
            continue
        matched.append({"rule": rule["name"], "files": hits[:8], "issue_words": word[:4]})
        add("pages", rule.get("pages"))
        add("shared_components", rule.get("components"))
        add("business_processes", rule.get("processes"))
        add("models", rule.get("models"))
        add("services", rule.get("services"))
        if rule.get("authorization"):
            add("authorization", [f"permissions for {rule['name'].replace('_', ' ')}"])
        responsive = responsive or bool(rule.get("responsive"))
        if rule.get("risk") == "high":
            risk = "high"
            reasons.append(f"{rule['name']}: " + (", ".join(hits[:2]) or "issue text: " + ", ".join(word[:2])))
        for chk in rule.get("checks", []):
            checks.append({**chk, "source": rule["name"], "process": False})
    derived = derive(files)
    add("models", derived["models"])
    add("services", derived["services"])
    add("apis", derived["apis"])
    if risk == "high":
        for process in areas["business_processes"]:
            checks.append({"title": f"{process} business process works end to end on the affected paths", "mandatory": True, "kind": "functional",
                           "source": "high-risk process rule", "process": True})
    unique, seen, counters = [], set(), {"functional": 0, "regression": 0}
    for chk in checks:
        if chk["title"] in seen:
            continue
        seen.add(chk["title"])
        if chk["kind"] == "regression":
            counters["regression"] += 1
            ident = f"REG-{counters['regression']}"
        else:
            counters["functional"] += 1
            ident = f"RC-{counters['functional']}"
        unique.append({"id": ident, "title": chk["title"], "mandatory": bool(chk["mandatory"]), "kind": chk["kind"], "source": chk["source"]})
    modules: list[str] = []
    for name in files:
        for pattern, module in H.CONFIG["path_modules"]:
            if re.search(pattern, name) and module not in modules:
                modules.append(module)
    scope = "multi-module" if len(modules) > 1 else "module" if len(modules) == 1 else "issue"
    all_modules = list(dict.fromkeys(m for _, m in H.CONFIG["path_modules"]))
    if not unique:
        unique.append({"id": "RC-1", "title": "The changed behaviour works as described in the issue", "mandatory": True, "kind": "functional", "source": "default"})
    record = {"at": H.now(), "issue": state["issue"]["number"], "task_type": state.get("task_type"), "changed_files": files, "files_sha": files_sha(state),
              "areas": {**areas, "responsive_layouts": responsive, "controllers": derived["controllers"]},
              "matched_rules": matched, "modules": modules, "excluded_modules": [m for m in all_modules if m not in modules],
              "risk": risk, "risk_reasons": reasons, "recommended_scope": scope, "required_checks": unique,
              "full_website_qa": "not part of this run; the user starts it separately (/nextplay-qa-full) when wanted",
              "scope_reason": f"Targeted QA ({scope}) from the impact analysis of {len(files)} changed file(s); "
                              f"{'high risk: ' + '; '.join(reasons[:2]) if risk == 'high' else 'normal risk'}; unrelated modules are not tested"}
    record["sha"] = sha_text(canon({k: v for k, v in record.items() if k != "at"}))
    return record


def cmd_impact(args) -> None:
    state = H.load(args.run)
    problems = []
    if not state["modified_files"]:
        problems.append("no modified files are recorded yet (set modified_files after implementation)")
    if not state.get("task_type"):
        problems.append("the issue has not been classified")
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    record = compute_impact(state)
    state["impact"] = record
    state["qa"]["required_scopes"] = [record["recommended_scope"]]
    H.save(state)
    brief = ["Targeted QA only. Do not test unrelated modules and do not run a full website QA.",
             f"Scope: {record['recommended_scope']} (modules: {', '.join(record['modules']) or 'n/a'}; risk: {record['risk']}).",
             "For every acceptance criterion AC-n and every check below write a case in cases.json whose `requirement` names the id:"]
    brief += [f"- {c['id']} [{'MANDATORY' if c['mandatory'] else 'planned'}] {c['title']}" for c in record["required_checks"]]
    brief.append("A mandatory check can be PASS, FAIL or BLOCKED; it can never be NOT APPLICABLE. Never mark an unexecuted check PASS.")
    H.out({"ok": True, "impact": record, "qa_brief": "\n".join(brief),
           "next": "qa-authorize <run> --from-impact, then qa-run.py start-dev <file>"})


def impact_problems(state: dict) -> list[str]:
    impact = state.get("impact")
    if not impact:
        return ["no impact analysis: run impact <run> first"]
    if impact["files_sha"] != files_sha(state):
        return ["the impact analysis is stale (modified files changed): run impact <run> again"]
    return []


def apply_impact(state: dict, args) -> None:
    problems = impact_problems(state)
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    impact = state["impact"]
    args.scope = impact["recommended_scope"]
    args.modules = ",".join(impact["modules"]) if args.scope in ("module", "multi-module") else ""
    args.user_decision = (f"Standing V3 workflow: the user invoked /nextplay-dev for issue #{state['issue']['number']}; "
                          f"targeted plan {impact['sha'][:12]} ({args.scope}); no full website QA")
    args.scope_reason = impact["scope_reason"]
    args.description = args.description or "Targeted QA: " + "; ".join(c["title"] for c in impact["required_checks"][:6])


def full_qa_problem(scopes: list[str], explicit_text: str | None) -> str | None:
    if enabled() and cfg().get("block_auto_full_qa") and "full" in scopes and not (explicit_text or "").strip():
        return ("full website QA is never part of a development run; it runs only when the user explicitly asks for it "
                "(pass --explicit-full with the user's own words), or separately with /nextplay-qa-full")
    return None


def case_problems(state: dict, qa_run: str) -> list[str]:
    """Every required targeted check needs its own result; mandatory checks can never be NOT APPLICABLE, failed or blocked."""
    impact = state.get("impact")
    if not enabled() or not impact:
        return []
    problems = []
    if impact["files_sha"] != files_sha(state):
        problems.append("the impact analysis is stale: run impact again before QA")
    cases = H.V2.read_cases(qa_run)
    cases = cases if isinstance(cases, list) else []
    by_ref: dict[str, list[dict]] = {}
    for case in cases:
        for ref in H.V2.refs(case):
            by_ref.setdefault(ref, []).append(case)
    for check in impact["required_checks"]:
        hits = by_ref.get(check["id"], [])
        if not hits:
            problems.append(f"required check {check['id']} ({check['title']}) has no recorded result")
            continue
        for case in hits:
            status = case.get("status")
            if status in ("FAIL", "BLOCKED"):
                problems.append(f"required check {check['id']}: {case.get('test_id')} {status}")
            elif status == "NOT APPLICABLE" and check["mandatory"]:
                problems.append(f"mandatory check {check['id']} ({check['title']}) cannot be NOT APPLICABLE")
    return problems


# ------------------------------------------------------------ evidence helper

def cmd_evidence_autoselect(args) -> None:
    state = H.load(args.run)
    manifest, problems = H.V2.load_manifest(state)
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    entries = manifest["entries"]
    cfg2 = H.V2.cfg()
    desktop, mobile = cfg2.get("desktop_min_width", 1024), cfg2.get("mobile_max_width", 480)

    def first(predicate):
        return next((e["id"] for e in entries if predicate(e)), None)

    wanted = [first(lambda e: e["phase"] == "before" and e["viewport"]["width"] >= desktop) or first(lambda e: e["phase"] == "before"),
              first(lambda e: e["phase"] == "after" and e["kind"] == "verification" and e["viewport"]["width"] >= desktop),
              first(lambda e: e["phase"] == "after" and e["kind"] == "verification" and e["viewport"]["width"] <= mobile),
              first(lambda e: e["phase"] == "before" and e["viewport"]["width"] <= mobile),
              first(lambda e: e["phase"] == "detail"), first(lambda e: e["phase"] == "regression")]
    ids = list(dict.fromkeys(i for i in wanted if i))[: cfg2.get("max_selected_screenshots", 6)]
    if not ids and H.V2.visual(state):
        H.out({"ok": False, "problems": ["no screenshots are available to select"]}, 1)
    if not ids:
        H.out({"ok": True, "selected": [], "note": "No screenshots required (backend-only with a recorded reason)."})
    args.ids = ",".join(ids)
    H.V2.cmd_evidence_select(args)


# ------------------------------------------------------------ preflight and next issue

def cmd_preflight(args) -> None:
    report = H.sync_check(fetch=args.fetch)
    verdict = report.get("verdict")
    action = {"up_to_date": "proceed", "ahead": "proceed", "behind_clean": "fast_forward"}.get(verdict, "stop")
    reasons = {"diverged": "local and remote both have new commits; never merge, rebase or reset automatically",
               "dirty_and_behind": "uncommitted changes and the remote has new commits; never stash or pull automatically"}
    changes = report.get("tracked_changes", []) + report.get("untracked_files", [])
    H.out({"ok": action != "stop", "action": action, "verdict": verdict, "branch": report.get("branch"), "ahead": report.get("ahead"),
           "behind": report.get("behind"), "existing_local_changes": changes,
           "preserve": "Existing local changes are preserved and never staged; an issue that must edit one of those files stops." if changes else None,
           "stop_reason": reasons.get(verdict, "the repository is not in a state that allows a safe run") if action == "stop" else None,
           "next": {"proceed": "init", "fast_forward": "sync-ff, then init", "stop": "report to the user and wait"}[action]}, 0 if action != "stop" else 1)


def cmd_next_issue(_args) -> None:
    try:
        issues = json.load(sys.stdin)
    except ValueError:
        H.out({"ok": False, "error": "stdin must be a JSON list of issues"}, 2)
    skip = {s.lower() for s in cfg()["skip_labels"]}
    priority = [p.lower() for p in cfg()["priority_labels"]]
    unfinished = {s["issue"]["number"] for s in H.open_runs()}
    eligible, skipped = [], []
    for item in issues if isinstance(issues, list) else []:
        number = item.get("number")
        labels = [str(l.get("name") if isinstance(l, dict) else l).lower() for l in item.get("labels", [])]
        why = []
        if str(item.get("state", "open")).lower() != "open":
            why.append("not open")
        if item.get("pull_request"):
            why.append("pull request")
        status = str(item.get("status") or "").lower()
        if status and status not in ("todo", "backlog"):
            why.append(f"status is {status}")
        if skip & set(labels):
            why.append("label: " + ", ".join(sorted(skip & set(labels))))
        if number in unfinished:
            why.append("an unfinished run exists")
        latest = H.ISSUES / f"issue-{number}" / "latest.json"
        if latest.is_file() and json.loads(latest.read_text()).get("status") == "done":
            why.append("already completed by a run")
        if why:
            skipped.append({"number": number, "reasons": why})
            continue
        rank = min((priority.index(l) for l in labels if l in priority), default=len(priority))
        eligible.append({"number": number, "title": item.get("title"), "rank": rank})
    eligible.sort(key=lambda e: (e["rank"], e["number"]))
    H.out({"ok": True, "eligible": eligible, "selected": eligible[0] if eligible else None, "skipped": skipped,
           "note": "Show the selection to the user; /nextplay-dev <n> is started only after they confirm. No issue starts automatically."})


# ------------------------------------------------------------ publication state

def stage_of(state: dict) -> str:
    status = state["status"]
    if status == "done":
        return "Done"
    if status in ("blocked", "abandoned", "rejected_local_only"):
        return status
    if not state.get("dev_authorization"):
        return "Waiting"
    if status in ("pushed", "push_failed", "approved"):
        return "Publication"
    if status == "qa_passed":
        return "Verified"
    if status == "needs_fix" and state["qa"]["attempts"] and state["qa"]["attempts"][-1]["result"] == "failed":
        return "Failed QA: correcting"
    if state["tests"] and state["tests"][-1]["status"] == "passed":
        return "Code review and QA"
    return "Development"


def publish_next(state: dict) -> dict:
    status, done = state["status"], state["completion"]
    if status == "done":
        return {"step": "complete", "detail": "the run is finished"}
    if status in ("blocked", "abandoned", "rejected_local_only"):
        return {"step": "stop", "detail": f"run is {status}: report the blocker to the user"}
    if status in ("in_progress", "needs_fix", "qa_pending", "qa_partial"):
        if not state["tests"] or state["tests"][-1]["status"] != "passed":
            return {"step": "tests", "detail": "run and record the automated tests"}
        if not state["review"] or state["review"][-1]["status"] != "clean":
            return {"step": "review", "detail": "independent code review (nextplay-code-reviewer)"}
        problems = impact_problems(state)
        if problems:
            return {"step": "impact", "detail": problems[0]}
        return {"step": "qa", "detail": "qa-authorize --from-impact, start-dev, website-qa, qa-attempt"}
    if status == "qa_passed":
        if not (state.get("evidence_manifest") or {}).get("verified"):
            return {"step": "evidence-build", "detail": "evidence-build, then evidence-verify"}
        if H.V2.visual(state) and not state.get("evidence_selection"):
            return {"step": "evidence-autoselect", "detail": "evidence-autoselect"}
        return {"step": "authorize-publication", "detail": "approve --decision approved --standing (manual approval via /nextplay-dev-commit when a condition applies)"}
    commit = state.get("commit") or {}
    if status in ("approved", "push_failed"):
        if not commit.get("sha"):
            return {"step": "commit", "detail": "commit-gate, stage-check, git add -- <issue files>, git commit, then record-commit --push-status pending"}
        return {"step": "push", "detail": f"push-gate, then push the RECORDED commit {commit['sha'][:12]}; never commit again", "commit": commit["sha"]}
    if status == "pushed":
        gate = H.finalize_gate(state, fetch=False)
        if not gate["can_close"]:
            return {"step": "hold", "detail": "; ".join(gate["problems"]) or gate["hold"]}
        if H.V2.upload_problems(state):
            return {"step": "upload-screenshots", "detail": "EVIDENCE_UPLOAD_PENDING: upload-bundle, attach the images on GitHub, upload-record (issue stays open)"}
        if not done.get("comment_url"):
            return {"step": "comment", "detail": "read the issue comments for the marker; if absent comment-draft, comment-check, post once, completion-record"}
        if not done.get("status_done_verified"):
            return {"step": "close", "detail": "issue-status plan --to Done, update_issue_status, read back closed, issue-status record"}
        return {"step": "finalize-record", "detail": "finalize-record"}
    return {"step": "unknown", "detail": f"unexpected status {status}"}


def cmd_publish_next(args) -> None:
    state = H.load(args.run)
    nxt = publish_next(state)
    pub = state.get("publication") or {}
    H.out({"ok": True, "run_id": state["run_id"], "stage": stage_of(state), **nxt, "failures": pub.get("failures", [])})


def cmd_publish_fail(args) -> None:
    state = H.load(args.run)
    if args.step not in ("push", "upload", "comment", "close", "commit", "status"):
        H.out({"ok": False, "error": "step must be push, upload, comment, close, commit or status"}, 1)
    text = args.reason or ""
    if H.SECRET_LIKE.search(text):
        H.out({"ok": False, "error": "the reason looks like a secret or local path"}, 1)
    pub = state.setdefault("publication", {"failures": []})
    pub.setdefault("failures", []).append({"step": args.step, "reason": text[:300], "at": H.now(), "next": publish_next(state)["step"]})
    H.save(state)
    H.out({"ok": True, "note": "Recorded. The issue stays open; /nextplay-dev-finalize resumes at the failed step without repeating completed ones.",
           "next": publish_next(state)})


def cmd_status_report(args) -> None:
    runs = [H.load(args.run)] if args.run else [H.load(s["run_id"]) for s in H.open_runs()]
    auth, problems = load_auth()
    rows = []
    for state in runs:
        attempt = H.V2.last_pass(state)
        rows.append({"issue": state["issue"]["number"], "title": state["issue"]["title"], "run_id": state["run_id"], "stage": stage_of(state),
                     "status": state["status"], "changed_files": state["modified_files"],
                     "tested_fingerprint": state["qa"].get("verified_fingerprint"), "current_fingerprint": H.fingerprint(),
                     "tests": state["tests"][-1] if state["tests"] else None, "review": state["review"][-1] if state["review"] else None,
                     "qa": {"attempts": len(state["qa"]["attempts"]), "max": state["qa"]["max_attempts"], "passed_run": attempt["qa_run"] if attempt else None,
                            "scope": (state.get("impact") or {}).get("recommended_scope"), "risk": (state.get("impact") or {}).get("risk"),
                            "required_checks": len((state.get("impact") or {}).get("required_checks", []))},
                     "evidence_manifest": state.get("evidence_manifest"), "upload": (state.get("upload") or {}).get("status"),
                     "publication_authorization": (state.get("approval") or {}).get("authorization", {}).get("id"),
                     "approval_source": (state.get("approval") or {}).get("source"), "commit": (state.get("commit") or {}).get("sha"),
                     "push_verified": (state.get("push") or {}).get("status") == "pushed", "comment_id": state["completion"].get("comment_id"),
                     "github_status": state["issue_status"]["current"], "next": publish_next(state),
                     "publication_failures": (state.get("publication") or {}).get("failures", [])})
    H.out({"standing_authorization": {"usable": not problems, "problems": problems, "id": (auth or {}).get("id"),
                                       "branches": (auth or {}).get("destination_branches"), "expires_at": (auth or {}).get("expires_at")},
           "runs": rows})


def resume_notes(state: dict) -> list[str]:
    if not enabled():
        return []
    notes = []
    nxt = publish_next(state)
    if state["status"] in ("approved", "pushed", "push_failed"):
        notes.append(f"publication pending at step '{nxt['step']}': {nxt['detail']} (resume with /nextplay-dev-finalize; nothing already done is repeated)")
    if state.get("impact") and impact_problems(state):
        notes.append("the impact analysis is stale: rerun impact and QA")
    if (state.get("approval") or {}).get("source") == "standing_authorization":
        _, problems = load_auth()
        notes += [f"standing authorization: {p}" for p in problems]
    return notes


def register(sub) -> None:
    ac = sub.add_parser("auth-config")
    ac.add_argument("action", choices=["show", "check", "set", "revoke"])
    ac.add_argument("--repository")
    ac.add_argument("--branches", default="")
    ac.add_argument("--allow-main", action="store_true")
    ac.add_argument("--main-acknowledgement", default="")
    for flag in ("--auto-commit", "--auto-push", "--auto-comment", "--auto-close", "--close-on-feature-branch"):
        ac.add_argument(flag, action="store_true")
    ac.add_argument("--manual-conditions", default=None)
    ac.add_argument("--days", type=int, default=0)
    ac.add_argument("--user-message", default="")
    pf = sub.add_parser("preflight")
    pf.add_argument("--fetch", action="store_true")
    sub.add_parser("next-issue")
    for name in ("impact", "publish-next", "push-gate"):
        sub.add_parser(name).add_argument("run")
    sub.add_parser("evidence-autoselect").add_argument("run")
    pc = sub.add_parser("publish-check")
    pc.add_argument("run")
    pc.add_argument("--branch", required=True)
    pc.add_argument("--message", required=True)
    pc.add_argument("--no-fetch", action="store_true")
    pfail = sub.add_parser("publish-fail")
    pfail.add_argument("run")
    pfail.add_argument("--step", required=True)
    pfail.add_argument("--reason", required=True)
    sr = sub.add_parser("status-report")
    sr.add_argument("run", nargs="?")


COMMANDS = {"auth-config": cmd_auth_config, "preflight": cmd_preflight, "next-issue": cmd_next_issue, "impact": cmd_impact,
            "evidence-autoselect": cmd_evidence_autoselect, "publish-check": cmd_publish_check, "push-gate": cmd_push_gate,
            "publish-next": cmd_publish_next, "publish-fail": cmd_publish_fail, "status-report": cmd_status_report}
