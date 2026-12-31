#!/usr/bin/env python3
"""PreToolUse guard for the website-qa subagent only.

Wired from the `hooks` block of .claude/agents/website-qa.md. It adds to the
project-wide .claude/hooks/security_guard.py and does not replace it.

It enforces what a tool allowlist cannot express:
  * no browsing or report writing without a current run authorization, which
    only the manually invoked /qa and nextplay-qa-* skills create;
  * file writes stay inside qa-reports/, and never touch the authorization;
  * browser navigation stays on the configured local host and port;
  * page scripts are read-only inspection.

Exit 0 = no objection, exit 2 = block. Any internal error blocks.
Click and script checks are pattern-based: a safety net, not a sandbox.
"""

from __future__ import annotations

import datetime as dt
import json
import re
import sys
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[2]
CONFIG = ROOT / "qa/config/project.json"
BROWSER = "mcp__playwright__browser_"

BROWSER_TOOLS = {
    "navigate", "navigate_back", "snapshot", "take_screenshot", "find",
    "console_messages", "network_requests", "network_request", "evaluate",
    "resize", "emulate_media", "wait_for", "hover", "click", "type",
    "fill_form", "select_option", "press_key", "handle_dialog", "tabs", "close",
}
READ_DIRS = (
    "app", "bootstrap", "config", "database", "docs", "lang", "public", "qa",
    "qa-reports", "resources", "routes", "tests",
)
READ_FILES = {
    "CLAUDE.md", "AGENTS.md", "README.md", "composer.json", "package.json",
    "vite.config.js", "phpunit.xml",
}
UNSAFE_SCRIPT = re.compile(
    r"\bfetch\b|XMLHttpRequest|sendBeacon|WebSocket|EventSource|import\s*\(|\beval\b|Function\s*\(|"
    r"\.\s*(submit|requestSubmit|click|dispatchEvent|remove|append\w*|replaceWith|replaceChild\w*|setAttribute|write)\s*\(|"
    r"cookie|localStorage|sessionStorage|indexedDB|csrf|password|"
    r"innerHTML\s*=|location\s*(=[^=]|\.\s*(href\s*=|assign|replace|reload))|\bopen\s*\(|[\w)\]]\s*\[\s*['\"`]",
    re.I,
)


def block(reason: str) -> None:
    print(f"QA GUARD: blocked. {reason}", file=sys.stderr)
    sys.exit(2)


def resolve(raw: str) -> Path:
    path = Path(raw).expanduser()
    return (path if path.is_absolute() else ROOT / path).resolve()


def inside(path: Path, base: Path) -> bool:
    base = base.resolve()
    return path == base or base in path.parents


def authorization(config: dict) -> dict:
    path = ROOT / config["paths"]["authorization"]
    if not path.is_file():
        block("No QA run is authorized. The user must start one with /qa or a /nextplay-qa-* command.")
    auth = json.loads(path.read_text())
    rules = config["authorization"]
    if auth.get("status") != "active":
        block("The QA run authorization is closed. The user must start a new run with /qa.")

    now = dt.datetime.now(dt.timezone.utc)
    started = dt.datetime.fromisoformat(auth["authorized_at"].replace("Z", "+00:00"))
    age = now - started
    if age < dt.timedelta(minutes=-5) or age > dt.timedelta(hours=rules["max_hours"]):
        block("The QA run authorization has expired. The user must start a new run with /qa.")

    confirmed = auth.get("environment", {})
    missing = [key for key in rules["required_true"] if confirmed.get(key) is not True]
    if missing:
        block("Environment isolation is not confirmed: " + ", ".join(missing))
    if confirmed.get("production_asset_requests") not in rules["production_asset_requests_values"]:
        block("The user has not decided on image requests to the production host.")
    return auth


def check_url(raw: str, config: dict, approvals: set) -> None:
    if raw == "about:blank":
        return
    url = urlsplit(raw)
    if (url.scheme != "http" or url.hostname not in config["allowed_hosts"]
            or url.port not in config["allowed_ports"] or url.username or url.password):
        block(f"Navigation is limited to {config['base_url']}.")
    path = re.sub(r"/+", "/", unquote(url.path)) or "/"
    if "/.." in path:
        block("Path traversal is not allowed in navigation.")
    for rule in config["guarded_paths"]:
        if re.search(rule["pattern"], path, re.I):
            if rule["approval"] is None:
                block(f"{path} is prohibited: {rule['reason']}.")
            if rule["approval"] not in approvals:
                block(f"{path} needs the '{rule['approval']}' approval: {rule['reason']}.")


def check_browser(action: str, args: dict, config: dict) -> None:
    if action not in BROWSER_TOOLS:
        block(f"browser_{action} is not available to the QA agent.")
    approvals = set(authorization(config).get("approvals", []))

    if args.get("url"):
        check_url(str(args["url"]), config, approvals)
    if args.get("filename"):
        if not inside(resolve(str(args["filename"])), ROOT / config["paths"]["evidence"]):
            block("Browser output files must be saved under qa-reports/evidence/.")
    if action == "evaluate" and UNSAFE_SCRIPT.search(str(args.get("function", ""))):
        block("Page scripts must be read-only inspection: no requests, clicks, DOM changes, "
              "storage or cookie access, or navigation.")
    if action == "click":
        label = " ".join(str(args.get(key, "")) for key in ("element", "target"))
        if not str(args.get("element", "")).strip():
            block("Describe the control in `element`, using its visible label, so the click can be checked.")
        for rule in config["guarded_click_words"]:
            if re.search(rule["pattern"], label, re.I) and not approvals.intersection(rule["approvals"]):
                needed = " or ".join(rule["approvals"]) or "none available: always prohibited"
                block(f"This click looks state-changing. Approval needed: {needed}.")


def check_write(raw: str, config: dict) -> None:
    path = resolve(raw)
    if not inside(path, ROOT / "qa-reports"):
        block("Writing is limited to qa-reports/.")
    # Compared without case: the default macOS file system ignores it.
    if str(path.parent).lower() == str((ROOT / config["paths"]["runs"]).resolve()).lower():
        block("Files directly in qa-reports/runs/ control authorization. Write inside the run's own folder.")
    if path.suffix not in {".md", ".json"}:
        block("Reports must be .md or .json files.")
    authorization(config)


def check_read(raw: str) -> None:
    path = resolve(raw)
    if not inside(path, ROOT):
        block("Reading is limited to this project.")
    relative = path.relative_to(ROOT.resolve())
    name = str(relative)
    allowed = relative.parts and (relative.parts[0] in READ_DIRS or name in READ_FILES)
    if not allowed or name.lower().startswith(("bootstrap/cache", "public/storage")):
        block(f"'{name}' is outside the source folders the QA agent may read.")


def main() -> None:
    payload = json.load(sys.stdin)
    tool = payload["tool_name"]
    args = payload.get("tool_input") or {}
    config = json.loads(CONFIG.read_text())

    if tool.startswith(BROWSER):
        check_browser(tool[len(BROWSER):], args, config)
    elif tool in {"Write", "Edit"}:
        check_write(args["file_path"], config)
    elif tool == "Read":
        check_read(args["file_path"])
    elif tool in {"Grep", "Glob"}:
        if not args.get("path"):
            block("Pass `path` with a source folder such as app/, routes/ or resources/.")
        check_read(args["path"])
        if ".." in str(args.get("pattern", "")) and tool == "Glob":
            block("Glob patterns may not leave the given folder.")
    else:
        block(f"{tool} is not available to the QA agent.")


if __name__ == "__main__":
    try:
        main()
    except SystemExit:
        raise
    except Exception as error:  # fail closed
        block(f"The request could not be checked ({type(error).__name__}).")
