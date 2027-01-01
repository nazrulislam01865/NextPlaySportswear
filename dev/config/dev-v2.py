#!/usr/bin/env python3
"""V2 extension for dev/config/dev-run.py: evidence-based gates.

Loaded by dev-run.py (never run directly). It adds, without touching application code:

  repro-record          Structured pre-development baseline (reproduction / current behaviour / design comparison).
  qa-baseline-authorize Authorizes a read-only website-qa run of the UNCHANGED code, to capture "before" evidence.
  baseline-record       Records that baseline run (evidence, never a QA verdict).
  evidence-build|verify Immutable, hashed screenshot manifest bound to issue, QA run, revision and fingerprint.
  evidence-select       The 1-6 screenshots that go to the approval dashboard and the GitHub comment.
  dashboard             Final approval dashboard; its SHA-256 is what the user's approval is bound to.
  upload-bundle|upload-record|upload-fail   Screenshot attachment hand-off (GitHub tools cannot upload files).
  comment-draft|comment-verify              Completion comment text and verification of a comment the user posted.
  lifecycle plan|record Logical stages (QA Failed, Ready for Approval, ...) mapped onto the supported GitHub statuses.

Nothing here writes to GitHub, commits, pushes or edits application files. QA results come only from the
website-qa agent's own files (cases.json, screenshots.json, report.json); this module validates them.
"""

from __future__ import annotations

import hashlib
import json
import re
import shutil
import struct
import sys
from pathlib import Path

H = None  # the host module (dev-run.py), bound at load time

STATUSES = ("PASS", "FAIL", "BLOCKED", "NOT APPLICABLE")
PHASES = ("before", "after", "detail", "regression", "extra")
LOCAL_LEAK = re.compile(r"file://|[A-Za-z]:\\|(^|[\s(\"'<=])/(Users|home|private|tmp|var)/|dev-reports/|qa-reports/|\.playwright-mcp", re.I)
URL_SECRET = re.compile(r"[?&](token|key|sig|signature|secret|password|session)=", re.I)
ATTACHMENT_URL = re.compile(
    r"^https://github\.com/user-attachments/assets/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$"
    r"|^https://github\.com/[\w.-]+/[\w.-]+/assets/\d+/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$"
    r"|^https://(private-)?user-images\.githubusercontent\.com/[\w./-]+$")
STAGES = {  # logical stage -> (supported GitHub status to set, who may enter it)
    "Todo": "Todo", "In Progress": "In progress", "In Review": "In review", "QA Failed": "In progress", "QA Blocked": "In progress",
    "Ready for Approval": "In review", "Awaiting Approval": "In review", "Verified": "In review", "Done": "Done"}


def bind(host) -> None:
    global H
    H = host


def cfg() -> dict:
    return H.CONFIG.get("v2", {})


def strict() -> bool:
    return bool(cfg().get("strict"))


def read_json(path: Path):
    try:
        return json.loads(path.read_text())
    except (OSError, ValueError):
        return None


def sha_file(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def sha_text(text: str) -> str:
    return hashlib.sha256(text.encode()).hexdigest()


def qa_folder(qa_run: str) -> Path:
    return H.ROOT / H.CONFIG["paths"]["qa_reports"] / "runs" / qa_run


def qa_evidence_folder(qa_run: str) -> Path:
    return H.ROOT / H.CONFIG["paths"]["qa_reports"] / "evidence" / qa_run


def evidence_root(state: dict) -> Path:
    return H.RUNS / state["run_id"] / "evidence" / f"issue-{state['issue']['number']}"


def rel(path: Path) -> str:
    return str(path.relative_to(H.ROOT))


def image_info(path: Path) -> dict | None:
    try:
        data = path.read_bytes()
    except OSError:
        return None
    if len(data) < 67:
        return None
    if data[:8] == b"\x89PNG\r\n\x1a\n" and data[12:16] == b"IHDR":
        width, height = struct.unpack(">II", data[16:24])
        return {"format": "png", "width": width, "height": height, "bytes": len(data)} if width and height else None
    if data[:3] == b"\xff\xd8\xff" and data[-2:] == b"\xff\xd9":
        return {"format": "jpeg", "width": None, "height": None, "bytes": len(data)}
    return None


def clean_text(text: str) -> list[str]:
    problems = []
    if H.SECRET_LIKE.search(text or ""):
        problems.append("looks like a secret or private local path")
    if URL_SECRET.search(text or ""):
        problems.append("contains a token-like query parameter")
    return problems


def visual(state: dict) -> bool:
    repro = state.get("repro") or {}
    return bool(repro.get("visual")) or state.get("task_type") in ("design", "ui_ux")


def responsive(state: dict) -> bool:
    return bool((state.get("repro") or {}).get("responsive")) or state.get("task_type") in ("design", "ui_ux")


# ----------------------------------------------------------- reproduction

def cmd_repro_record(args) -> None:
    state = H.load(args.run)
    try:
        data = json.load(sys.stdin)
    except ValueError:
        H.out({"ok": False, "error": "stdin must be a JSON object"}, 2)
    modes = ("reproduced", "not_reproduced", "new_feature", "new_design", "backend_only")
    problems = []
    mode = data.get("mode")
    if mode not in modes:
        problems.append(f"mode must be one of {modes}")
    for key in ("expected", "actual"):
        if not str(data.get(key, "")).strip():
            problems.append(f"{key} is required")
    if not data.get("steps"):
        problems.append("steps are required")
    if mode in ("reproduced", "not_reproduced", "new_design") and not data.get("urls"):
        problems.append("affected urls are required")
    if mode in ("reproduced", "not_reproduced", "new_design"):
        for key in ("browser", "viewport"):
            if not data.get(key):
                problems.append(f"{key} is required")
        for key in ("console_errors", "network_errors", "response_data"):
            if key not in data:
                problems.append(f"{key} must be present (use an empty list or 'none observed')")
    if mode == "not_reproduced" and not str(data.get("limitation", "")).strip():
        problems.append("limitation is required: say honestly why the issue could not be reproduced")
    if data.get("visual") and mode != "backend_only" and not data.get("baseline_qa_run"):
        problems.append("a visual baseline needs baseline_qa_run (the website-qa run that captured the 'before' screenshots)")
    if mode == "backend_only" and not str(data.get("no_screenshot_reason", "")).strip():
        problems.append("backend_only needs no_screenshot_reason; test and response evidence replace screenshots")
    problems += [f"record: {p}" for p in clean_text(json.dumps(data))]
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    record = {key: data.get(key) for key in ("mode", "urls", "steps", "expected", "actual", "browser", "viewport", "console_errors",
                                             "network_errors", "response_data", "limitation", "baseline_qa_run", "no_screenshot_reason")}
    record.update(visual=bool(data.get("visual")) and mode != "backend_only", responsive=bool(data.get("responsive")),
                  issue=state["issue"]["number"], initial_revision=H.git("rev-parse", "HEAD"), initial_fingerprint=H.fingerprint(),
                  recorded_at=H.now(), accepted_by_user=args.accepted_by_user or None)
    state["repro"] = record
    if mode == "not_reproduced" and not args.accepted_by_user:
        state["blockers"].append("issue could not be reproduced: investigate further or ask the user; no baseline exists")
        H.save(state)
        H.out({"ok": True, "baseline_valid": False, "note": "No baseline recorded as valid. Investigate further or ask the user to clarify "
               "(or accept proceeding: repro-record --accepted-by-user \"<answer>\"). Never fabricate a baseline."})
    kind = {"reproduced": "reproduction", "not_reproduced": "reproduction", "new_feature": "current_behaviour",
            "new_design": "current_behaviour", "backend_only": "current_behaviour"}[mode]
    state["evidence"].setdefault(kind, []).append({"at": H.now(), "note": f"{mode}: {data['actual'][:200]}", "files": []})
    H.save(state)
    H.out({"ok": True, "baseline_valid": True, "evidence_kind": kind, "initial_revision": record["initial_revision"],
           "visual": record["visual"], "next": "visual baselines need qa-baseline-authorize, then baseline-record" if record["visual"] else "ready"})


def cmd_qa_baseline_authorize(args) -> None:
    state = H.load(args.run)
    problems = []
    if not state.get("dev_authorization"):
        problems.append("development was never authorized by the user")
    if not state.get("task_type"):
        problems.append("the issue has not been classified")
    if state["modified_files"]:
        problems.append("a baseline must be captured before implementation changes any file")
    if not args.user_decision.strip():
        problems.append("the user's decision text is required")
    if state["status"] in ("blocked",) + H.TERMINAL:
        problems.append(f"run is {state['status']}")
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    for old in state["qa"]["authorizations"]:
        if old["status"] == "authorized":
            old["status"] = "superseded"
    import datetime as dt
    stamp = dt.datetime.now(dt.timezone.utc)
    auth = {"id": f"QAAUTH-{len(state['qa']['authorizations']) + 1}", "run_id": state["run_id"], "issue": state["issue"]["number"],
            "repository": H.SLUG, "scope": "baseline", "modules": [], "approvals": [], "fingerprint": H.fingerprint(),
            "description": args.description or f"Baseline of issue #{state['issue']['number']}: {state['issue']['title']}",
            "scope_reason": "Capture the unchanged behaviour (before screenshots and measurements) before any implementation",
            "user_decision": args.user_decision, "created_at": H.now(),
            "expires_at": (stamp + dt.timedelta(hours=H.CONFIG["qa_authorization"]["hours"])).strftime("%Y-%m-%dT%H:%M:%S+00:00"),
            "status": "authorized", "consumed_by": None}
    state["qa"]["authorizations"].append(auth)
    H.save(state)
    path = H.RUNS / state["run_id"] / f"qa-auth-{auth['id']}.json"
    path.write_text(json.dumps(auth, indent=2) + "\n")
    H.out({"ok": True, "authorization": auth, "file": rel(path), "next": f"python3 qa/config/qa-run.py start-dev {rel(path)}"})


def cmd_baseline_record(args) -> None:
    state = H.load(args.run)
    auth = next((a for a in state["qa"]["authorizations"] if a.get("consumed_by") == args.qa_run and a["scope"] == "baseline"), None)
    if not auth:
        H.out({"ok": False, "error": "that QA run did not consume a baseline authorization of this run"}, 1)
    folder = qa_folder(args.qa_run)
    problems = [f"missing {n}" for n in ("report.json", "cases.json", "screenshots.json") if not (folder / n).is_file()]
    if auth["fingerprint"] != H.fingerprint():
        problems.append("the code changed since the baseline was authorized: it no longer describes the original behaviour")
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    state["qa"].setdefault("baselines", []).append({"qa_run": args.qa_run, "at": H.now(), "fingerprint": auth["fingerprint"],
                                                    "revision": H.git("rev-parse", "HEAD")})
    H.save(state)
    H.out({"ok": True, "note": "Baseline recorded as evidence only; it is never a QA verdict."})


# ----------------------------------------------------------- QA case results

def read_cases(qa_run: str):
    return read_json(qa_folder(qa_run) / "cases.json")


def refs(case: dict) -> list[str]:
    value = case.get("requirement")
    return [str(v) for v in value] if isinstance(value, list) else [str(value)]


def case_problems(state: dict, qa_run: str) -> list[str]:
    """Every acceptance criterion needs its own recorded result; any mandatory FAIL/BLOCKED stops a PASS."""
    if not strict():
        return []
    cases = read_cases(qa_run)
    if not isinstance(cases, list) or not cases:
        return ["cases.json is missing or empty: the QA agent must record one result per acceptance criterion"]
    problems, seen, covered = [], set(), set()
    shots = read_json(qa_folder(qa_run) / "screenshots.json") or []
    shot_names = {s.get("file") for s in shots if isinstance(s, dict)}
    for case in cases:
        tid = case.get("test_id") if isinstance(case, dict) else None
        if not tid or tid in seen:
            problems.append(f"case without a unique test_id: {tid}")
            continue
        seen.add(tid)
        for key in ("requirement", "scenario", "steps", "expected", "actual", "status"):
            if not case.get(key):
                problems.append(f"{tid}: {key} is missing")
        status = case.get("status")
        if status not in STATUSES:
            problems.append(f"{tid}: status must be one of {STATUSES}")
        if status == "NOT APPLICABLE" and len(str(case.get("reason", ""))) < 10:
            problems.append(f"{tid}: NOT APPLICABLE needs a reason")
        if status in ("FAIL", "BLOCKED") and case.get("mandatory", True):
            problems.append(f"{tid} ({', '.join(refs(case))}): {status}")
        for ref in case.get("evidence") or []:
            if ref not in shot_names:
                problems.append(f"{tid}: evidence {ref} is not listed in screenshots.json")
        if status != "NOT APPLICABLE":
            covered.update(refs(case))
        elif len(str(case.get("reason", ""))) >= 10:
            covered.update(refs(case))
    for number in range(1, len(state["issue"].get("acceptance_criteria") or []) + 1):
        if f"AC-{number}" not in covered:
            problems.append(f"acceptance criterion AC-{number} has no recorded test result")
    return problems


def failed_case_ids(qa_run: str | None) -> list[str]:
    cases = read_cases(qa_run) if qa_run else None
    return [c["test_id"] for c in cases if isinstance(c, dict) and c.get("status") in ("FAIL", "BLOCKED")] if isinstance(cases, list) else []


# ----------------------------------------------------------- evidence manifest

def manifests(state: dict) -> list[Path]:
    return sorted(evidence_root(state).glob("manifest-*.json"))


def cmd_evidence_build(args) -> None:
    state = H.load(args.run)
    problems = []
    if not state.get("repro"):
        problems.append("no baseline record: run repro-record first")
    fp = H.fingerprint()
    runs = [(b["qa_run"], "baseline", b["fingerprint"]) for b in state["qa"].get("baselines", [])]
    passed = [a for a in state["qa"]["attempts"] if a["result"] == "passed" and a["fingerprint"] == fp and a.get("qa_run")]
    if not passed:
        problems.append("no passed QA run for the current implementation")
    runs += [(a["qa_run"], "verification", a["fingerprint"]) for a in passed]
    entries, root, previous = [], evidence_root(state), None
    old = manifests(state)
    if old:
        previous = read_json(old[-1])
    for qa_run, kind, run_fp in runs:
        shots = read_json(qa_folder(qa_run) / "screenshots.json")
        cases = read_cases(qa_run)
        if not isinstance(shots, list):
            problems.append(f"{qa_run}: screenshots.json is missing")
            continue
        case_ids = {c.get("test_id") for c in cases} if isinstance(cases, list) else set()
        for shot in shots:
            name = shot.get("file", "") if isinstance(shot, dict) else ""
            tag = f"{qa_run}/{name}"
            if not name or "/" in name or "\\" in name or name.startswith("."):
                problems.append(f"{tag}: invalid file name")
                continue
            width = (shot.get("viewport") or {}).get("width")
            if shot.get("phase") not in PHASES or not isinstance(width, int) or not (shot.get("viewport") or {}).get("height"):
                problems.append(f"{tag}: phase and a numeric viewport are required")
                continue
            for key in ("test_id", "url", "captured_at", "description"):
                if not str(shot.get(key, "")).strip():
                    problems.append(f"{tag}: {key} is missing")
            if shot.get("test_id") not in case_ids:
                problems.append(f"{tag}: test_id {shot.get('test_id')} does not match a recorded test case of {qa_run}")
            for text in (name, str(shot.get("description", "")), str(shot.get("url", ""))):
                problems += [f"{tag}: {p}" for p in clean_text(text)]
            source = qa_evidence_folder(qa_run) / name
            info = image_info(source)
            if not info:
                problems.append(f"{tag}: image is missing, unreadable or not a PNG/JPEG")
                continue
            digest = sha_file(source)
            dest = root / qa_run / name
            if dest.exists() and sha_file(dest) != digest:
                problems.append(f"{tag}: evidence was changed after it was recorded; evidence is never overwritten")
                continue
            entries.append({"id": "", "qa_run": qa_run, "kind": kind, "phase": shot["phase"], "file": name, "test_id": shot["test_id"],
                            "url": shot["url"], "viewport": shot["viewport"], "captured_at": shot["captured_at"],
                            "description": shot["description"], "sha256": digest, "bytes": info["bytes"], "format": info["format"],
                            "fingerprint": run_fp, "snapshot": f"{qa_run}/{name}", "_source": source, "_dest": dest})
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    for number, entry in enumerate(entries, 1):
        entry["id"] = f"E{number:02d}"
        entry["_dest"].parent.mkdir(parents=True, exist_ok=True)
        if not entry["_dest"].exists():
            shutil.copyfile(entry["_source"], entry["_dest"])
        entry["_dest"].chmod(0o444)
    qa_runs = [{"id": q, "kind": k, "report_sha256": sha_file(qa_folder(q) / "report.json") if (qa_folder(q) / "report.json").is_file() else None,
                "cases_sha256": sha_file(qa_folder(q) / "cases.json") if (qa_folder(q) / "cases.json").is_file() else None} for q, k, _ in runs]
    manifest = {"schema": 2, "issue": state["issue"]["number"], "run_id": state["run_id"], "generated_at": H.now(),
                "revision": H.git("rev-parse", "HEAD"), "working_tree_fingerprint": fp, "qa_runs": qa_runs,
                "entries": [{k: v for k, v in e.items() if not k.startswith("_")} for e in entries]}
    root.mkdir(parents=True, exist_ok=True)
    path = root / f"manifest-{len(manifests(state)) + 1:03d}.json"
    path.write_text(json.dumps(manifest, indent=2) + "\n")
    path.chmod(0o444)
    digest = sha_file(path)
    if state.get("approval") and (state.get("evidence_manifest") or {}).get("sha256") != digest:
        state["approval"] = None
        state["blockers"].append("approval cancelled: the evidence manifest changed")
    state["evidence_manifest"] = {"path": rel(path), "sha256": digest, "fingerprint": fp, "count": len(entries), "verified": False}
    state.pop("evidence_selection", None)
    found = evidence_problems(state)
    state["evidence_manifest"]["verified"] = not found
    H.save(state)
    H.out({"ok": not found, "problems": found, "manifest": rel(path), "sha256": digest, "entries": len(entries),
           "next": "evidence-select to choose the screenshots for the dashboard and the GitHub comment"}, 0 if not found else 1)


def load_manifest(state: dict):
    record = state.get("evidence_manifest")
    if not record:
        return None, ["no evidence manifest: run evidence-build"]
    path = H.ROOT / record["path"]
    if not path.is_file() or sha_file(path) != record["sha256"]:
        return None, ["the evidence manifest is missing or was modified"]
    return read_json(path), []


def evidence_problems(state: dict, check_fingerprint: bool = True) -> list[str]:
    manifest, problems = load_manifest(state)
    if problems:
        return problems
    if check_fingerprint and manifest["working_tree_fingerprint"] != H.fingerprint():
        problems.append("code changed after the evidence was recorded: tested implementation differs from the working tree")
    root = evidence_root(state)
    for entry in manifest["entries"]:
        path = root / entry["snapshot"]
        info = image_info(path) if path.is_file() else None
        if not info:
            problems.append(f"{entry['id']} {entry['file']}: image missing or unreadable")
        elif sha_file(path) != entry["sha256"]:
            problems.append(f"{entry['id']} {entry['file']}: hash differs from the manifest (evidence changed)")
    entries = manifest["entries"]
    if visual(state):
        if not any(e["phase"] == "before" for e in entries):
            problems.append("a mandatory 'before' screenshot of the original behaviour is missing")
        after = [e for e in entries if e["phase"] == "after" and e["kind"] == "verification"]
        if not any(e["viewport"]["width"] >= cfg().get("desktop_min_width", 1024) for e in after):
            problems.append("a mandatory 'after' desktop screenshot of the verified implementation is missing")
        if responsive(state) and not any(e["viewport"]["width"] <= cfg().get("mobile_max_width", 480) for e in after):
            problems.append("a mandatory 'after' mobile screenshot is missing for this responsive change")
    elif not (state.get("repro") or {}).get("no_screenshot_reason"):
        problems.append("no screenshots are required only for backend-only work with a recorded no_screenshot_reason")
    return problems


def cmd_evidence_verify(args) -> None:
    state = H.load(args.run)
    problems = evidence_problems(state)
    manifest, _ = load_manifest(state)
    state.setdefault("evidence_manifest", {})["verified"] = not problems if state.get("evidence_manifest") else False
    H.save(state)
    entries = manifest["entries"] if manifest else []
    warnings = []
    if visual(state) and not 3 <= len(entries) <= 6:
        warnings.append(f"{len(entries)} screenshots recorded; 3-6 relevant ones are normal (before, after desktop/mobile, detail, regression)")
    H.out({"ok": not problems, "problems": problems, "warnings": warnings, "entries": len(entries)}, 0 if not problems else 1)


def cmd_evidence_select(args) -> None:
    state = H.load(args.run)
    problems = evidence_problems(state)
    manifest, _ = load_manifest(state)
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    by_id = {e["id"]: e for e in manifest["entries"]}
    ids = [i for i in args.ids.split(",") if i]
    limit = cfg().get("max_selected_screenshots", 6)
    unknown = [i for i in ids if i not in by_id]
    chosen = [by_id[i] for i in ids if i in by_id]
    if unknown:
        problems.append(f"not in the manifest: {', '.join(unknown)}")
    if len(set(ids)) != len(ids) or len(ids) > limit:
        problems.append(f"select 1-{limit} distinct screenshots")
    if visual(state):
        if not any(e["phase"] == "before" for e in chosen):
            problems.append("select at least one 'before' screenshot")
        if not any(e["phase"] == "after" and e["viewport"]["width"] >= cfg().get("desktop_min_width", 1024) for e in chosen):
            problems.append("select at least one 'after' desktop screenshot")
        if responsive(state) and not any(e["phase"] == "after" and e["viewport"]["width"] <= cfg().get("mobile_max_width", 480) for e in chosen):
            problems.append("select at least one 'after' mobile screenshot")
    elif ids:
        pass
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    state["evidence_selection"] = {"at": H.now(), "manifest_sha256": state["evidence_manifest"]["sha256"],
                                   "files": [{"id": e["id"], "file": e["file"], "qa_run": e["qa_run"], "phase": e["phase"], "sha256": e["sha256"],
                                              "snapshot": e["snapshot"]} for e in chosen]}
    state["upload"] = {"status": "not_started", "urls": {}}
    if state.get("approval"):
        state["approval"] = None
        state["blockers"].append("approval cancelled: the selected evidence changed")
    H.save(state)
    H.out({"ok": True, "selected": [e["id"] for e in chosen]})


# ----------------------------------------------------------- dashboard and approval binding

def last_pass(state: dict):
    fp = state["qa"].get("verified_fingerprint")
    attempts = [a for a in state["qa"]["attempts"] if a["result"] == "passed" and a["fingerprint"] == fp and a.get("qa_run")]
    return attempts[-1] if attempts else None


def marker_text(state: dict) -> str:
    return H.completion_marker(state)


def build_dashboard(state: dict, message: str, branch: str) -> dict:
    problems = []
    attempt = last_pass(state)
    manifest, found = load_manifest(state)
    problems += found
    problems += evidence_problems(state) if not found else []
    if state["status"] not in ("qa_passed", "approved"):
        problems.append(f"run status is {state['status']}; QA must have passed")
    if not state["tests"] or state["tests"][-1]["status"] != "passed":
        problems.append("automated tests have not passed")
    if not state["review"] or state["review"][-1]["status"] != "clean":
        problems.append("independent code review is not clean")
    if visual(state) and not state.get("evidence_selection"):
        problems.append("no screenshots selected (evidence-select)")
    selection = (state.get("evidence_selection") or {}).get("files", [])
    cases = (read_cases(attempt["qa_run"]) if attempt else None) or []
    auth = next((a for a in state["qa"]["authorizations"] if attempt and a.get("consumed_by") == attempt["qa_run"]), {})
    report = qa_folder(attempt["qa_run"]) / "report.json" if attempt else None
    counts: dict[str, int] = {}
    for case in cases:
        counts[case.get("status", "?")] = counts.get(case.get("status", "?"), 0) + 1
    data = {
        "issue": {"number": state["issue"]["number"], "title": state["issue"]["title"]},
        "task_type": state.get("task_type"), "root_cause": state.get("root_cause"),
        "implementation_summary": state.get("implementation_summary"), "modified_files": sorted(state["modified_files"]),
        "tests": state["tests"][-1] if state["tests"] else None, "review": state["review"][-1] if state["review"] else None,
        "qa": {"run_id": attempt["qa_run"] if attempt else None, "scope": attempt["scope"] if attempt else None,
               "scope_reason": auth.get("scope_reason"), "attempts": len(state["qa"]["attempts"]),
               "report_sha256": sha_file(report) if report and report.is_file() else None, "case_counts": counts,
               "cases": [{"test_id": c.get("test_id"), "requirement": refs(c), "status": c.get("status")} for c in cases]},
        "limitations": state.get("limitations") or [],
        "evidence": {"directory": rel(evidence_root(state)), "manifest": (state.get("evidence_manifest") or {}).get("path"),
                     "manifest_sha256": (state.get("evidence_manifest") or {}).get("sha256"),
                     "selected": [{k: s[k] for k in ("id", "file", "qa_run", "phase", "sha256")} for s in selection]},
        "implementation_fingerprint": state["qa"].get("verified_fingerprint"),
        "git": {"branch": H.git("rev-parse", "--abbrev-ref", "HEAD", check=False), "target_branch": branch,
                "remote_sha": H.git("rev-parse", f"{H.REMOTE}/{branch}", check=False) or None, "baseline_sha": state["baseline"]["sha"]},
        "proposed_commit_message": message,
    }
    data["proposed_completion_comment_sha256"] = sha_text(draft_comment(state, data, "{{COMMIT_SHA}}", {}))
    return {"data": data, "sha": sha_text(json.dumps(data, sort_keys=True)), "problems": problems,
            "screenshots": [rel(evidence_root(state) / s["snapshot"]) for s in selection]}


def draft_comment(state: dict, data: dict, sha: str, urls: dict) -> str:
    qa = data["qa"]
    lines = [f"## Implementation completed: #{data['issue']['number']} {data['issue']['title']}", "",
             f"**Root cause:** {data['root_cause']}", "", f"**Solution:** {data['implementation_summary']}", "",
             f"**QA scope:** {qa['scope']} ({qa['scope_reason']})  \n**QA run ID:** `{qa['run_id']}`", "", "### Acceptance criteria results",
             "| Test | Requirement | Result |", "|---|---|---|"]
    lines += [f"| {c['test_id']} | {', '.join(c['requirement'])} | {c['status']} |" for c in qa["cases"]]
    tests = data["tests"] or {}
    lines += ["", f"### Automated tests\n{tests.get('status')}: {tests.get('summary') or tests.get('command')}", "",
              "### Regression results\n" + ("\n".join(f"- {c['test_id']}: {c['status']}" for c in qa["cases"]
                                                    if any(r.upper().startswith("REG") for r in c["requirement"])) or "- none recorded"), ""]
    manifest = read_json(H.ROOT / data["evidence"]["manifest"]) if data["evidence"]["manifest"] else None
    viewports = sorted({f"{e['viewport']['width']}x{e['viewport']['height']}" for e in (manifest or {}).get("entries", [])})
    repro = state.get("repro") or {}
    lines += [f"### Browser and viewports\n{repro.get('browser') or 'n/a'}; viewport emulation only: {', '.join(viewports) or 'n/a'}", ""]
    lines.append("### Before and after")
    for item in data["evidence"]["selected"]:
        name = f"{item['phase']}: {item['file']}"
        lines.append(f"![{name}]({urls[item['id']]})" if item["id"] in urls else f"![{name}]({{{{IMG:{item['id']}}}}})")
    lines += ["", "### Known limitations"] + ([f"- {x}" for x in data["limitations"]] or ["- None recorded"]) + [""]
    lines += [f"**Commit:** [{sha}](https://github.com/{H.SLUG}/commit/{sha})", f"**Verified destination branch:** `{data['git']['target_branch']}`",
              "**Final result:** PASS", "", marker_text(state) if state.get("commit") or sha != "{{COMMIT_SHA}}" else "{{MARKER}}"]
    return "\n".join(lines) + "\n"


def cmd_dashboard(args) -> None:
    state = H.load(args.run)
    built = build_dashboard(state, args.message, args.branch)
    data = built["data"]
    md = [f"# Approval dashboard: #{data['issue']['number']} {data['issue']['title']}", f"Type: {data['task_type']} · target branch `{args.branch}`",
          f"**Root cause:** {data['root_cause']}", f"**Implementation:** {data['implementation_summary']}",
          "**Files:** " + ", ".join(data["modified_files"]), f"**Tests:** {data['tests']}", f"**Code review:** {data['review']}",
          f"**QA:** run `{data['qa']['run_id']}`, scope {data['qa']['scope']} ({data['qa']['scope_reason']}), {data['qa']['attempts']} attempt(s), cases {data['qa']['case_counts']}",
          "**Limitations:** " + ("; ".join(data["limitations"]) or "none recorded"),
          f"**Evidence:** {data['evidence']['directory']}, manifest {data['evidence']['manifest']}",
          f"**Proposed commit message:** {args.message}", f"**Dashboard SHA-256 (approval binds to this):** {built['sha']}"]
    H.out({"ok": not built["problems"], "problems": built["problems"], "dashboard_sha": built["sha"], "markdown": "\n\n".join(md),
           "screenshots": built["screenshots"], "data": data,
           "show": "Display each screenshot with the Read tool (images render in the app) before asking for approval."},
          0 if not built["problems"] else 1)


def approval_binding(state: dict, message: str, branch: str, dashboard_sha: str | None) -> dict:
    """Strict-mode checks for approve. Returns the binding to store, or exits with the problems."""
    if not strict():
        return {}
    built = build_dashboard(state, message or "", branch)
    problems = list(built["problems"])
    if not dashboard_sha:
        problems.append("the approval must name the dashboard that was shown (--dashboard-sha from the dashboard command)")
    elif dashboard_sha != built["sha"]:
        problems.append("the dashboard changed since it was shown to the user; show it again")
    if problems:
        H.out({"ok": False, "error": "approval is not bound to a complete, verified dashboard", "problems": problems}, 1)
    return {"dashboard_sha256": built["sha"], "qa_report_sha256": built["data"]["qa"]["report_sha256"], "qa_run": built["data"]["qa"]["run_id"],
            "manifest_sha256": built["data"]["evidence"]["manifest_sha256"], "selected": (state.get("evidence_selection") or {}).get("files", []),
            "destination_branch": branch}


def commit_problems(state: dict) -> list[str]:
    binding = (state.get("approval") or {}).get("binding")
    if not strict():
        return []
    if not binding:
        return ["the approval has no evidence binding"]
    problems = []
    attempt = last_pass(state)
    report = qa_folder(binding["qa_run"]) / "report.json"
    if not report.is_file() or sha_file(report) != binding["qa_report_sha256"]:
        problems.append("the verified QA report changed since approval")
    if not attempt or attempt["qa_run"] != binding["qa_run"]:
        problems.append("the verified QA run is no longer the approved one")
    if (state.get("evidence_manifest") or {}).get("sha256") != binding["manifest_sha256"]:
        problems.append("the evidence manifest changed since approval")
    problems += [f"evidence invalid since approval: {p}" for p in evidence_problems(state)]
    for item in binding["selected"]:
        path = evidence_root(state) / item["snapshot"]
        if not path.is_file() or sha_file(path) != item["sha256"]:
            problems.append(f"approved screenshot {item['id']} changed")
    return problems


# ----------------------------------------------------------- screenshot upload and completion comment

def upload_state(state: dict) -> dict:
    return state.setdefault("upload", {"status": "not_started", "urls": {}})


def selected(state: dict) -> list[dict]:
    return (state.get("evidence_selection") or {}).get("files", [])


def upload_problems(state: dict) -> list[str]:
    if not selected(state):
        return []
    up = upload_state(state)
    if up["status"] != "complete":
        return ["EVIDENCE_UPLOAD_PENDING: the selected screenshots have no verified GitHub attachment URLs yet"]
    return []


def cmd_comment_draft(args) -> None:
    state = H.load(args.run)
    if not state.get("commit"):
        H.out({"ok": False, "error": "the commit must exist first"}, 1)
    attempt = last_pass(state)
    approval = state.get("approval") or {}
    built = build_dashboard(state, (approval.get("message") or ""), approval.get("destination_branch") or "")
    urls = {item["id"]: upload_state(state)["urls"].get(item["id"]) for item in selected(state) if upload_state(state)["urls"].get(item["id"])}
    text = draft_comment(state, built["data"], state["commit"]["sha"], urls)
    pending = [i["id"] for i in selected(state) if i["id"] not in urls]
    H.out({"ok": True, "comment": text, "images_pending": pending, "qa_run": attempt["qa_run"] if attempt else None})


def cmd_upload_bundle(args) -> None:
    state = H.load(args.run)
    problems = evidence_problems(state, check_fingerprint=False)  # usually run after the commit, which changes HEAD
    if problems or not selected(state):
        H.out({"ok": False, "problems": problems or ["no selected screenshots"]}, 1)
    folder = H.RUNS / state["run_id"] / "upload-bundle"
    folder.mkdir(parents=True, exist_ok=True)
    files = []
    for number, item in enumerate(selected(state), 1):
        target = folder / f"{number:02d}-{item['phase']}-{item['file']}"
        if not target.exists():
            shutil.copyfile(evidence_root(state) / item["snapshot"], target)
        files.append({"id": item["id"], "bundle_file": rel(target), "sha256": item["sha256"]})
    (folder / "README.txt").write_text(
        "Screenshot bundle for the GitHub completion comment. Drag these files into a comment box on the issue\n"
        "(GitHub uploads them and inserts ![..](https://github.com/user-attachments/assets/...) links), copy the generated\n"
        "URLs, and give them to /nextplay-dev-finalize. Check that no private data is visible before uploading.\n"
        + "".join(f"{f['id']}  {Path(f['bundle_file']).name}\n" for f in files))
    up = upload_state(state)
    if up["status"] != "complete":
        up["status"] = "EVIDENCE_UPLOAD_PENDING"
    up["bundle"] = files
    H.save(state)
    H.out({"ok": True, "status": up["status"], "bundle_folder": rel(folder), "files": files,
           "note": "The github_nps_issues tools cannot upload files. Ask the user to upload these images through the GitHub comment box, "
                   "then run upload-record with the URLs GitHub generated. The issue stays open meanwhile."})


def cmd_upload_record(args) -> None:
    state = H.load(args.run)
    up = upload_state(state)
    wanted = {item["id"] for item in selected(state)}
    mapping, problems = {}, []
    for pair in args.map:
        key, _, url = pair.partition("=")
        if key not in wanted:
            problems.append(f"{key} is not a selected screenshot")
        elif not ATTACHMENT_URL.match(url):
            problems.append(f"{key}: not a GitHub attachment URL (https://github.com/user-attachments/assets/<uuid>)")
        else:
            mapping[key] = url
    mapping = {**up["urls"], **mapping}
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    up["urls"] = mapping
    up["status"] = "complete" if wanted <= set(mapping) else "EVIDENCE_UPLOAD_PENDING"
    up["recorded_at"] = H.now()
    H.save(state)
    H.out({"ok": True, "status": up["status"], "missing": sorted(wanted - set(mapping))})


def cmd_upload_fail(args) -> None:
    state = H.load(args.run)
    up = upload_state(state)
    up["status"], up["failure"] = "EVIDENCE_UPLOAD_PENDING", {"reason": args.reason, "at": H.now()}
    H.save(state)
    H.out({"ok": True, "status": up["status"], "note": "The issue stays open; rerun /nextplay-dev-finalize after the upload succeeds."})


def comment_problems(state: dict, body: str) -> list[str]:
    problems = []
    if H.completion_marker(state) not in body:
        problems.append("the completion comment must contain the run marker (duplicate prevention)")
    if H.SECRET_LIKE.search(body) or LOCAL_LEAK.search(body):
        problems.append("comment contains a secret-like value, a local file path or a local file link")
    if not strict():
        return problems
    attempt = last_pass(state)
    commit = (state.get("commit") or {}).get("sha", "")
    for label, needle in (("QA run ID", attempt["qa_run"] if attempt else None), ("commit SHA", commit), ("root cause", "Root cause"),
                          ("acceptance criteria results", "Acceptance criteria"), ("destination branch", (state.get("approval") or {}).get("destination_branch"))):
        if not needle or needle not in body:
            problems.append(f"the completion comment lacks the {label}")
    problems += upload_problems(state)
    urls = upload_state(state)["urls"]
    images = re.findall(r"!\[[^\]]*\]\(([^)\s]+)\)", body)
    for item in selected(state):
        if urls.get(item["id"]) and urls[item["id"]] not in images:
            problems.append(f"screenshot {item['id']} is not embedded with its verified attachment URL")
    for url in images:
        if url not in urls.values():
            problems.append(f"image URL is not a recorded GitHub attachment URL: {url[:60]}")
    return problems


def finalize_problems(state: dict) -> list[str]:
    """Extra closure conditions: verified evidence, attached screenshots, a checked comment."""
    if not strict():
        return []
    # the commit itself changes HEAD, so the tree fingerprint is no longer comparable here; hashes still are
    problems = [f"evidence: {p}" for p in evidence_problems(state, check_fingerprint=False)] + upload_problems(state)
    if not (state["completion"].get("body_checked")):
        problems.append("the completion comment was not verified (comment-check or comment-verify)")
    return problems


def cmd_comment_verify(args) -> None:
    """Verify a comment the user posted by hand (read back through the MCP) and record it once."""
    state = H.load(args.run)
    gate = H.finalize_gate(state, fetch=False)
    body = sys.stdin.read()
    problems = list(gate["problems"]) + ([gate["hold"]] if gate["hold"] else []) + comment_problems(state, body)
    match = re.fullmatch(rf"https://github\.com/{re.escape(H.SLUG)}/issues/{state['issue']['number']}#issuecomment-(\d+)", args.comment_url)
    if not match:
        problems.append("the comment URL must be https://github.com/<owner>/<repo>/issues/<this issue>#issuecomment-<id>")
    if state["completion"].get("comment_url"):
        problems.append("a completion comment is already recorded for this run")
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    state["completion"].update(comment_url=args.comment_url, comment_id=match.group(1), comment_at=H.now(), body_checked=True,
                               posted_by="user", qa_run=(last_pass(state) or {}).get("qa_run"))
    H.save(state)
    H.out({"ok": True, "comment_id": match.group(1)})


def finalize_next(state: dict, gate: dict) -> str | None:
    done = state["completion"]
    if not strict() or done.get("status_done_verified") or not gate["can_close"]:
        return None
    if upload_problems(state):
        return "upload-bundle, ask the user to upload the screenshots, then upload-record --map E01=<url> ... (EVIDENCE_UPLOAD_PENDING)"
    if not done.get("comment_url"):
        return "read the issue comments; if the marker is absent: comment-draft, comment-check, post it, then completion-record " \
               "(or the user posted it: comment-verify --comment-url)"
    return None


# ----------------------------------------------------------- lifecycle stages

def stage_key(state: dict, stage: str) -> str:
    return f"{stage}:{len(state['qa']['attempts'])}"


def cmd_lifecycle(args) -> None:
    state = H.load(args.run)
    stage = args.stage
    problems = []
    if stage not in STAGES:
        H.out({"ok": False, "error": f"stage must be one of {list(STAGES)}"}, 1)
    if stage == "Done":
        problems.append("Done is set only through /nextplay-dev-finalize")
    if not state.get("dev_authorization"):
        problems.append("development was not authorized by the user")
    status = state["status"]
    if stage in ("QA Failed", "QA Blocked") and not any(a["result"] != "passed" for a in state["qa"]["attempts"]):
        problems.append("no failed or blocked QA attempt is recorded")
    if stage == "Verified" and status not in ("qa_passed", "approved", "pushed"):
        problems.append("QA has not passed")
    if stage == "Ready for Approval" and not (status == "qa_passed" and (state.get("evidence_manifest") or {}).get("verified")):
        problems.append("QA must have passed with a verified evidence manifest")
    if stage == "Awaiting Approval" and not state.get("evidence_manifest"):
        problems.append("the dashboard needs a verified evidence manifest")
    life = state.setdefault("lifecycle", {"stage": None, "history": [], "posted": []})
    key = stage_key(state, stage)
    marker = f"<!-- nextplay-dev-progress:{state['run_id']}:{key} -->"
    if args.action == "plan":
        if key in life["posted"]:
            problems.append("this progress update was already posted for this QA attempt (duplicate prevented)")
        if problems:
            H.out({"ok": False, "problems": problems}, 1)
        text = f"**Development progress: {stage}** (run {state['run_id']})\n\n{args.note or ''}\n\n{marker}"
        if H.SECRET_LIKE.search(text) or LOCAL_LEAK.search(text):
            H.out({"ok": False, "problems": ["the note looks like a secret or a local path"]}, 1)
        H.out({"ok": True, "github_status": STAGES[stage], "comment": text, "marker": marker,
               "note": "Set the GitHub status with issue-status plan/record when it differs from the current one. The comment is optional "
                       "progress information (add_issue_comment); the issue is never closed here."})
    if problems:
        H.out({"ok": False, "problems": problems}, 1)
    if key in life["posted"]:
        H.out({"ok": False, "problems": ["already recorded"]}, 1)
    life["posted"].append(key)
    life["stage"] = stage
    life["history"].append({"stage": stage, "at": H.now(), "comment_url": args.comment_url})
    H.save(state)
    H.out({"ok": True, "stage": stage})


# ----------------------------------------------------------- hooks used by the core

def scope_reason(state: dict, scope: str, given: str | None) -> str:
    if given:
        return given
    profile = H.TYPES.get(state.get("task_type") or "") or {}
    for item_scope, _modules, reason in profile.get("qa", []):
        if item_scope == scope:
            return reason
    triggers = [n for n in state["modified_files"] if any(re.search(t, n) for t in H.CONFIG["full_qa_triggers"])]
    if scope == "full" and triggers:
        return "shared layout, routing, middleware, auth, cart, checkout or pricing code changed: " + ", ".join(triggers[:5])
    return f"scope '{scope}' chosen by the user for this change"


def resume_notes(state: dict) -> list[str]:
    notes = []
    if state.get("repro") and state["repro"]["mode"] == "not_reproduced" and not state["repro"].get("accepted_by_user"):
        notes.append("the issue was not reproduced: investigate or ask the user before implementing")
    if state.get("evidence_manifest") and not state["evidence_manifest"].get("verified"):
        notes.append("the evidence manifest is not verified")
    if state.get("upload", {}).get("status") == "EVIDENCE_UPLOAD_PENDING":
        notes.append("EVIDENCE_UPLOAD_PENDING: screenshots still need GitHub attachment URLs")
    return notes


def register(sub) -> None:
    def add(name, *flags, **kw):
        parser = sub.add_parser(name)
        parser.add_argument("run")
        for flag, options in flags:
            parser.add_argument(flag, **options)
        return parser
    add("repro-record", ("--accepted-by-user", {}))
    add("qa-baseline-authorize", ("--user-decision", {"required": True}), ("--description", {}))
    add("baseline-record", ("--qa-run", {"required": True}))
    for name in ("evidence-build", "evidence-verify", "upload-bundle", "comment-draft"):
        add(name)
    add("evidence-select", ("--ids", {"required": True}))
    add("dashboard", ("--message", {"required": True}), ("--branch", {"required": True}))
    add("upload-record", ("--map", {"nargs": "+", "required": True}))
    add("upload-fail", ("--reason", {"required": True}))
    add("comment-verify", ("--comment-url", {"required": True}))
    life = sub.add_parser("lifecycle")
    life.add_argument("action", choices=["plan", "record"])
    life.add_argument("run")
    life.add_argument("--stage", required=True)
    life.add_argument("--note")
    life.add_argument("--comment-url")


COMMANDS = {"repro-record": cmd_repro_record, "qa-baseline-authorize": cmd_qa_baseline_authorize, "baseline-record": cmd_baseline_record,
            "evidence-build": cmd_evidence_build, "evidence-verify": cmd_evidence_verify, "evidence-select": cmd_evidence_select,
            "dashboard": cmd_dashboard, "upload-bundle": cmd_upload_bundle, "upload-record": cmd_upload_record,
            "upload-fail": cmd_upload_fail, "comment-draft": cmd_comment_draft, "comment-verify": cmd_comment_verify,
            "lifecycle": cmd_lifecycle}
