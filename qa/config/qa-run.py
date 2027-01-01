#!/usr/bin/env python3
"""Start and finish NextPlay QA runs for the one-click nextplay-qa-* skills.

  start <mode>      Authorize a run. Called by a skill before its agent starts;
                    a non-zero exit cancels the skill, so nothing runs.
  start-dev FILE    Authorize a development-triggered run from a record written by
                    dev-run.py qa-authorize (single use, bound to issue, scope, fingerprint).
  finish            Close the run and check its reports. Called by the
                    website-qa agent's Stop hook.
  status            Show the standing confirmation and any active run.
  confirm --days N  Record the user's standing confirmation. Run only by the
                    /qa skill, straight after the user has given it.
  withdraw          Remove the standing confirmation.
  close             Close an abandoned run, after the user agrees.

It never reads environment files or cached config, and cannot verify isolation:
it only records what the user stated.
"""

from __future__ import annotations

import argparse
import collections
import datetime as dt
import hashlib
import json
import subprocess
import sys
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CONFIG = json.loads((ROOT / "qa/config/project.json").read_text())
PATHS = {key: ROOT / value for key, value in CONFIG["paths"].items()}
UTC = dt.timezone.utc


def stop(message: str) -> None:
    print(f"QA RUN NOT STARTED. {message}")
    sys.exit(1)


def load(path: Path) -> dict | None:
    return json.loads(path.read_text()) if path.is_file() else None


def save(path: Path, data: dict) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    temporary = path.with_name(path.name + ".tmp")
    temporary.write_text(json.dumps(data, indent=2) + "\n")
    temporary.replace(path)


def when(text: str) -> dt.datetime:
    return dt.datetime.fromisoformat(text.replace("Z", "+00:00"))


def stamp(moment: dt.datetime) -> str:
    return moment.strftime("%Y-%m-%dT%H:%M:%S+00:00")


def is_active(auth: dict | None) -> bool:
    if not auth or auth.get("status") != "active":
        return False
    limit = dt.timedelta(hours=CONFIG["authorization"]["max_hours"])
    return dt.datetime.now(UTC) - when(auth["authorized_at"]) < limit


def confirmation_problem(confirmation: dict | None) -> str | None:
    if not confirmation:
        return "There is no standing confirmation that this environment is isolated."
    if dt.datetime.now(UTC) >= when(confirmation["expires_at"]):
        return "The standing confirmation has expired."
    environment = confirmation.get("environment", {})
    if any(environment.get(key) is not True for key in CONFIG["authorization"]["required_true"]):
        return "The standing confirmation is incomplete."
    return None


def tree_state() -> dict | None:
    def git(*args: str) -> str:
        return subprocess.run(["git", *args], cwd=ROOT, capture_output=True, text=True,
                              check=True, timeout=30).stdout
    try:
        files = [line for line in git("status", "--porcelain", "-uall").splitlines()
                 if "qa-reports/" not in line]
        return {"commit": git("rev-parse", "--short", "HEAD").strip(), "files": files,
                "diff": hashlib.sha256(git("diff", "HEAD").encode()).hexdigest()}
    except (OSError, subprocess.SubprocessError):
        return None


def start(mode: str) -> None:
    if mode not in CONFIG["menu_runs"]["modes"]:
        stop(f"'{mode}' is not a one-click mode.")
    if is_active(load(PATHS["authorization"])):
        stop("Another QA run is active. Wait for it to finish. If it was abandoned, run /qa to close it.")
    confirmation = load(PATHS["confirmation"])
    problem = confirmation_problem(confirmation)
    if problem:
        stop(f"{problem} Run /qa and confirm it there, then start this command again.")
    if mode == "regression":
        register = load(PATHS["register_json"]) or {}
        pending = [issue["id"] for issue in register.get("issues", [])
                   if issue.get("status") in ("open", "fixed-pending-retest")]
        if not pending:
            stop("The issue register has nothing to retest.")
    try:
        with urllib.request.urlopen(CONFIG["base_url"] + "/up", timeout=15) as response:
            healthy = response.status == 200
    except OSError:
        healthy = False
    if not healthy:
        stop(f"The local site at {CONFIG['base_url']} is not responding. Start your local server first.")

    now = dt.datetime.now(UTC)
    run_id = f"QA-{now.astimezone():%Y%m%d-%H%M%S}-{mode}"
    approvals = CONFIG["menu_runs"]["approvals"].get(mode, [])
    tree = tree_state()
    for key in ("runs", "evidence"):
        (PATHS[key] / run_id).mkdir(parents=True)
    save(PATHS["authorization"], {
        "run_id": run_id, "status": "active", "authorized_at": stamp(now),
        "mode": mode, "argument": "", "environment": confirmation["environment"],
        "approvals": approvals,
        "approval_notes": f"One-click run. Standing confirmation given {confirmation['confirmed_at']}.",
        "tree": tree,
    })

    scope = CONFIG["modes"][mode]
    print("QA RUN AUTHORIZED")
    print(f"- Run ID: {run_id}")
    print(f"- Mode: {mode}. Modules: {', '.join(scope['modules']) or 'from the issue register'}. Depth: {scope['depth']}.")
    print(f"- Run directory: {CONFIG['paths']['runs']}/{run_id}/ (exists)")
    print(f"- Evidence directory: {CONFIG['paths']['evidence']}/{run_id}/ (exists)")
    print(f"- Git commit: {tree['commit'] + (' with uncommitted changes' if tree['files'] else '') if tree else 'not recorded'}")
    print(f"- Isolation: standing confirmation by the user on {confirmation['confirmed_at']}, "
          f"valid until {confirmation['expires_at']}. Not independently verified.")
    if "login" in approvals:
        print("- Approvals: login, for the admin panel only. The user signs in personally. "
              "Nothing else that changes state is approved.")
    else:
        print("- Approvals: none. Read-only run as a guest.")
    if mode == "regression":
        print(f"- Issues to retest: {', '.join(pending)}")


DEV_SCOPE_MODE = {"issue": "issue", "module": "module", "multi-module": "module", "regression": "regression", "full": "full",
                  "baseline": "issue"}  # baseline: read-only capture of the unchanged behaviour before implementation


def start_dev(auth_file: str) -> None:
    """Authorize a QA run for the development workflow, from a record the orchestrator wrote with
    `dev-run.py qa-authorize` after the user chose the scope. Single use; bound to run, issue, scope and
    implementation fingerprint. Standing isolation confirmation is still required. The existing
    `start` modes and the /qa skill are untouched."""
    path = (ROOT / auth_file).resolve()
    dev_runs = (ROOT / "dev-reports/runs").resolve()
    if dev_runs not in path.parents or not path.name.startswith("qa-auth-") or not path.is_file():
        stop("That is not a development QA authorization record.")
    dev = load(path)
    try:
        expired = dt.datetime.now(UTC) >= when(dev["expires_at"])
        scope, modules = dev["scope"], dev["modules"]
        approvals = dev.get("approvals", [])
        mode = DEV_SCOPE_MODE[scope]
    except (KeyError, ValueError):
        stop("The development QA authorization record is malformed.")
    if dev.get("status") != "authorized" or dev.get("consumed_by"):
        stop("That development QA authorization was already used or replaced. Ask the orchestrator to authorize again.")
    if expired:
        stop("That development QA authorization has expired. Ask the orchestrator to authorize again.")
    if dev.get("repository") != "nazrulislam01865/NextPlaySportswear":
        stop("The authorization names another repository.")
    state = load(path.parent / "state.json") or {}
    if state.get("status") in ("blocked", "done", "abandoned", "rejected_local_only"):
        stop(f"The development run is {state.get('status')}.")
    fingerprint = subprocess.run([sys.executable, str(ROOT / "dev/config/dev-run.py"), "fingerprint"], cwd=ROOT,
                                 capture_output=True, text=True, timeout=120).stdout.strip()
    if not fingerprint or fingerprint != dev.get("fingerprint"):
        stop("The code changed after QA was authorized. The orchestrator must authorize QA again for the current implementation.")
    if is_active(load(PATHS["authorization"])):
        stop("Another QA run is active. Wait for it to finish.")
    confirmation = load(PATHS["confirmation"])
    problem = confirmation_problem(confirmation)
    if problem:
        stop(f"{problem} Run /qa and confirm it there, then ask the orchestrator to start QA again.")
    if mode == "regression":
        register = load(PATHS["register_json"]) or {}
        if not any(i.get("status") in ("open", "fixed-pending-retest") for i in register.get("issues", [])):
            stop("The issue register has nothing to retest.")
    try:
        with urllib.request.urlopen(CONFIG["base_url"] + "/up", timeout=15) as response:
            healthy = response.status == 200
    except OSError:
        healthy = False
    if not healthy:
        stop(f"The local site at {CONFIG['base_url']} is not responding. Start your local server first.")

    now = dt.datetime.now(UTC)
    run_id = f"QA-{now.astimezone():%Y%m%d-%H%M%S}-dev-{scope}"
    suffix = 1
    while (PATHS["runs"] / run_id).exists():  # two authorizations in one second must not share a folder
        suffix += 1
        run_id = f"QA-{now.astimezone():%Y%m%d-%H%M%S}-dev-{scope}-{suffix}"
    tree = tree_state()
    for key in ("runs", "evidence"):
        (PATHS[key] / run_id).mkdir(parents=True)
    save(PATHS["authorization"], {
        "run_id": run_id, "status": "active", "authorized_at": stamp(now), "mode": mode,
        "argument": dev.get("description", ""), "modules": modules, "environment": confirmation["environment"],
        "approvals": approvals, "dev_run": dev["run_id"], "dev_issue": dev["issue"], "dev_scope": scope,
        "dev_fingerprint": fingerprint, "dev_authorization": dev["id"],
        "approval_notes": f"Development-triggered. User chose scope '{scope}' for issue #{dev['issue']}: {dev.get('user_decision', '')}",
        "tree": tree,
    })
    dev["status"], dev["consumed_by"], dev["consumed_at"] = "consumed", run_id, stamp(now)
    save(path, dev)
    state_path = path.parent / "state.json"
    if state_path.is_file():
        record = load(state_path)
        for item in record["qa"]["authorizations"]:
            if item["id"] == dev["id"]:
                item.update(status="consumed", consumed_by=run_id)
        save(state_path, record)
    print("QA RUN AUTHORIZED")
    print(f"- Run ID: {run_id}")
    print(f"- Development run: {dev['run_id']}, GitHub issue #{dev['issue']}. Scope: {scope}. "
          f"Modules: {', '.join(modules) or 'from the issue register' if mode == 'regression' else ', '.join(modules) or 'derived from the issue'}.")
    print(f"- Run directory: {CONFIG['paths']['runs']}/{run_id}/ (exists)")
    print(f"- Evidence directory: {CONFIG['paths']['evidence']}/{run_id}/ (exists)")
    print(f"- Implementation fingerprint: {fingerprint[:16]}. Git commit: "
          f"{tree['commit'] + (' with uncommitted changes' if tree['files'] else '') if tree else 'not recorded'}")
    print(f"- Isolation: standing confirmation by the user on {confirmation['confirmed_at']}, "
          f"valid until {confirmation['expires_at']}. Not independently verified.")
    print("- Approvals: login, admin panel only; the user signs in personally." if "login" in approvals
          else "- Approvals: none. Read-only run as a guest.")


def report_problems(run_id: str, dev_run: bool = False) -> list[str]:
    folder = PATHS["runs"] / run_id
    missing = [name for name in ("report.md", "report.json", "inventory.json") if not (folder / name).is_file()]
    if missing:
        return ["missing " + ", ".join(missing)]
    problems = []
    if dev_run:  # development-triggered runs also record per-criterion results and screenshot metadata
        for name, label in (("cases.json", "one result per acceptance criterion"), ("screenshots.json", "screenshot metadata (a list, empty if none)")):
            if not isinstance(load(folder / name), list):
                problems.append(f"{name} is missing or not a list: {label}")
    try:
        inventory = load(folder / "inventory.json")
        report = load(folder / "report.json")
        checks = inventory if isinstance(inventory, list) else next(
            value for value in inventory.values()
            if isinstance(value, list) and value and "status" in value[0])
        counts = collections.Counter(check["status"] for check in checks)
        totals = report["totals"]
        if totals["planned"] != len(checks):
            problems.append(f"report plans {totals['planned']} checks, inventory has {len(checks)}")
        for status in ("passed", "failed", "blocked", "skipped", "untested"):
            if totals.get(status, 0) != counts.get(status, 0):
                problems.append(f"{status}: report {totals.get(status, 0)}, inventory {counts.get(status, 0)}")
        if counts.get("planned"):
            problems.append(f"{counts['planned']} checks have no result")
        for issue in report.get("confirmed_issues", []):
            if not (PATHS["issues"] / f"{issue}.md").is_file():
                problems.append(f"{issue} has no issue file")
    except (ValueError, KeyError, TypeError, AttributeError, StopIteration) as error:
        problems.append(f"report files could not be read ({type(error).__name__})")
    return problems


def finish() -> None:
    auth = load(PATHS["authorization"])
    if not auth or auth.get("status") != "active":
        return
    run_id = auth["run_id"]
    problems = report_problems(run_id, bool(auth.get("dev_run")))
    before, after = auth.get("tree"), tree_state()
    if before and after and before != after:
        problems.append("project files outside qa-reports/ changed during the run (by the run or by you); check git status")
    auth["status"] = "closed"
    auth["closed_at"] = stamp(dt.datetime.now(UTC))
    save(PATHS["authorization"], auth)
    save(PATHS["runs"] / run_id / "finish-check.json",
         {"run_id": run_id, "closed_at": auth["closed_at"], "problems": problems})
    result = "Report checks passed." if not problems else "Check these: " + "; ".join(problems) + "."
    print(json.dumps({"systemMessage": f"QA run {run_id} closed. {result} "
                                       f"Report: {PATHS['runs'] / run_id / 'report.md'}"}))


def confirm(days: int) -> None:
    if days not in CONFIG["menu_runs"]["confirmation_days"]:
        sys.exit(f"Days must be one of {CONFIG['menu_runs']['confirmation_days']}.")
    now = dt.datetime.now(UTC)
    environment = {key: True for key in CONFIG["authorization"]["required_true"]}
    environment["production_asset_requests"] = CONFIG["authorization"]["production_asset_requests_decision"]["value"]
    save(PATHS["confirmation"], {"confirmed_by": "user", "confirmed_at": stamp(now),
                                 "expires_at": stamp(now + dt.timedelta(days=days)), "environment": environment})
    status()


def status() -> None:
    confirmation = load(PATHS["confirmation"])
    problem = confirmation_problem(confirmation)
    print(problem or f"Standing confirmation valid until {confirmation['expires_at']}.")
    auth = load(PATHS["authorization"])
    print(f"Active run: {auth['run_id']}, since {auth['authorized_at']}." if is_active(auth) else "No active run.")


def close() -> None:
    auth = load(PATHS["authorization"])
    if auth:
        auth["status"] = "closed"
        save(PATHS["authorization"], auth)
    print("No run is active.")


def main() -> None:
    parser = argparse.ArgumentParser(description="NextPlay QA run control")
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("start").add_argument("mode")
    commands.add_parser("start-dev").add_argument("auth_file")
    commands.add_parser("confirm").add_argument("--days", type=int, required=True)
    for name in ("finish", "status", "withdraw", "close"):
        commands.add_parser(name)
    args = parser.parse_args()
    if args.command == "start":
        start(args.mode)
    elif args.command == "start-dev":
        start_dev(args.auth_file)
    elif args.command == "confirm":
        confirm(args.days)
    elif args.command == "withdraw":
        PATHS["confirmation"].unlink(missing_ok=True)
        status()
    else:
        {"finish": finish, "status": status, "close": close}[args.command]()


if __name__ == "__main__":
    main()
