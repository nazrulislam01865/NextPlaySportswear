#!/usr/bin/env python3
"""PreToolUse guard for the nextplay-developer and nextplay-code-reviewer subagents only.

Wired from the `hooks` block of their agent files. It adds to .claude/hooks/security_guard.py and does
not replace it. A tool allowlist cannot express these limits, so this enforces them:

  * these agents never advance workflow state: only read-only dev-run.py commands, never qa-run.py;
  * no git command that changes history, the index, refs, branches or remotes;
  * no GitHub access from the shell (gh, GitHub API URLs, `claude mcp`);
  * no writes to workflow, QA, guard or settings files.

GitHub MCP tools are not in these agents' tool lists, so they cannot call them at all.
Exit 0 = no objection, exit 2 = block. Any internal error blocks. Pattern based: a safety net, not a sandbox.
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
READ_ONLY_DEV_RUN = {"fingerprint", "show", "sync-check", "list", "resume"}
GIT_WRITE = re.compile(
    r"\bgit\s+(?:-\S+\s+)*(commit|push|pull|stash|reset|checkout|switch|restore|clean|rebase|merge|cherry-pick|revert|"
    r"add|rm|mv|tag|am|apply|config|remote\s+(add|set-url|remove|rename)|branch\s+-[dDmMcC]|update-ref|gc|prune|worktree)\b")
OTHER = re.compile(r"--force|--no-verify|\bgh\s|api\.github\.com|github\.com/.*/(issues|pulls)|\bclaude\s+mcp|qa-run\.py|qa-guard\.py", re.I)
PROTECTED = re.compile(r"(^|/)(dev/config|dev-reports|qa/config|qa-reports/runs|\.claude)(/|$)|(^|/)qa/(checklists|templates)/")


def block(reason: str) -> None:
    print(f"DEV GUARD: blocked. {reason}", file=sys.stderr)
    sys.exit(2)


def main() -> None:
    try:
        event = json.load(sys.stdin)
        tool, args = event.get("tool_name", ""), event.get("tool_input", {}) or {}
    except ValueError:
        block("unreadable tool call")
    if tool == "Bash":
        command = str(args.get("command", ""))
        if GIT_WRITE.search(command):
            block("only read-only git is allowed to this agent; the orchestrator owns every git change")
        if OTHER.search(command):
            block("this agent may not touch GitHub, QA authorization or force/no-verify flags")
        for match in re.finditer(r"dev-run\.py\s+(\S+)", command):
            if match.group(1) not in READ_ONLY_DEV_RUN:
                block(f"dev-run.py {match.group(1)} changes workflow state; only the orchestrator may run it")
    elif tool in ("Edit", "Write", "MultiEdit", "NotebookEdit"):
        raw = str(args.get("file_path") or args.get("notebook_path") or "")
        try:
            rel = str(Path(raw).expanduser().resolve().relative_to(ROOT))
        except ValueError:
            block("writes outside the project are not allowed")
        if PROTECTED.search(rel):
            block(f"{rel} is workflow, QA or configuration state and is not editable by this agent")
    sys.exit(0)


if __name__ == "__main__":
    try:
        main()
    except SystemExit:
        raise
    except Exception:  # fail closed
        block("internal error")
