#!/usr/bin/env python3
"""NextPlay PreToolUse security guard (proposed replacement).

Install as .claude/hooks/security_guard.py and wire it with the matcher
"Bash|Read|Edit|MultiEdit|Write|NotebookEdit|Grep|Glob" (see INSTALL.md).

Blocks, for coding agents:
  * reading/copying/editing .env files, cached config, private uploads, logs,
    SQL dumps and other secret-bearing paths;
  * destructive Artisan database commands, Tinker, config/optimize cache
    commands, composer test/setup, direct database/Redis clients;
  * direct PHPUnit/Pest/artisan test runs (only scripts/security-safe-test.sh
    is allowed, and only as a single un-chained command);
  * destructive SQL text, deleting database files or directories;
  * changing file protection or the Claude safety settings/hooks;
  * repository-wide searches for secret-looking patterns.

Protocol: reads the hook JSON payload on stdin. Exit 0 = allow. Exit 2 =
block; stderr starts with "SAFETY BLOCK" and is shown to the agent.
Malformed payloads fail closed. Standard library only.
"""

from __future__ import annotations

import json
import os
import re
import shlex
import sys

MARKER = "SAFETY BLOCK (NextPlay security guard)"

# --------------------------------------------------------------------------
# Paths
# --------------------------------------------------------------------------

# .env, .env.local, config/.env.production ... but not .env.example.
ENV_FILE = re.compile(r"(^|[/\\\s'\"=<>|;&(])\.env(?!\.example\b)(\.[\w.-]+)?(?=$|[\s'\"|;&)<>/\\])", re.I)

SENSITIVE_PATHS = [
    (re.compile(r"(^|/)bootstrap/cache/config\.php$", re.I), "cached Laravel config may contain secrets"),
    (re.compile(r"(^|/)storage/app/private(/|$)", re.I), "private customer uploads"),
    (re.compile(r"(^|/)storage/logs(/|$)", re.I), "application logs may contain customer data"),
    (re.compile(r"\.(sql|dump|sqlite3?|db|bak)$", re.I), "database files and dumps"),
    (re.compile(r"\.(pem|key|p12|pfx|crt)$", re.I), "keys and certificates"),
    (re.compile(r"(^|/)(auth\.json|id_rsa|id_ed25519)$", re.I), "credential files"),
]

PROTECTED_CONFIG = re.compile(r"(^|/)\.claude/(settings(\.local)?\.json|hooks/)", re.I)

SECRET_SEARCH = re.compile(
    r"(DB_PASSWORD|DB_USERNAME|APP_KEY|SECRET|TOKEN|PASSWORD|API_KEY|PRIVATE KEY|STRIPE_|FLOWTRACK_INTEGRATION)",
    re.I,
)

# --------------------------------------------------------------------------
# Bash rules applied to the full command text
# --------------------------------------------------------------------------

TEXT_RULES = [
    (ENV_FILE, "references a .env file (secrets must never be read, copied or edited)"),
    (re.compile(r"\b(printenv|phpinfo\s*\()", re.I), "may print environment secrets"),
    (re.compile(r"artisan\s+(config:show|env\b|env:decrypt|env:encrypt|about\b)", re.I), "may reveal environment secrets"),
    (re.compile(r"artisan\s+(migrate:(fresh|refresh|reset|rollback|install)|migrate(\s|$)|db:(wipe|seed|show|table|monitor)|db(\s|$)|schema:(drop|dump)|queue:(clear|flush)|model:prune)", re.I),
     "runs an Artisan database command"),
    (re.compile(r"artisan\s+tinker\b", re.I), "runs Tinker"),
    (re.compile(r"artisan\s+(config:(clear|cache)|optimize(:clear)?\b|cache:clear|route:(clear|cache)|event:(clear|cache))", re.I),
     "changes Laravel's cached config/route state"),
    (re.compile(r"\bcomposer\b(?:\s+--?[\w-]+(?:=\S+)?)*\s+(run(-script)?\s+)?(test|setup)\b", re.I),
     "runs composer test/setup (config:clear / migrate --force)"),
    (re.compile(r"\bdrop\s+(table|database|schema|view|index)\b", re.I), "contains SQL DROP"),
    (re.compile(r"\btruncate\s+(table\s+)?\w", re.I), "contains SQL TRUNCATE"),
    (re.compile(r"\bdelete\s+from\b", re.I), "contains SQL DELETE FROM"),
    (re.compile(r"\b(chmod|chflags|chown|sudo)\b", re.I), "changes file protection or escalates privileges"),
    (PROTECTED_CONFIG, "touches the Claude safety settings or hooks"),
    (re.compile(r"(cat|less|more|head|tail|grep|rg|sed|awk|cp|mv|scp|base64|xxd|strings|open|php|python3?)\b[^;&|]*bootstrap/cache/config\.php", re.I),
     "reads cached Laravel config"),
    (re.compile(r"storage/app/private", re.I), "touches private customer uploads"),
]

DB_CLIENTS = {
    "mysql", "mariadb", "mysqldump", "mariadb-dump", "mysqladmin", "mysqlimport",
    "psql", "pg_dump", "pg_dumpall", "pg_restore", "sqlite3", "sqlite",
    "redis-cli", "mongo", "mongosh", "mongodump", "mongorestore",
}
TEST_RUNNERS = {"phpunit", "pest", "paratest"}
SHELLS = {"bash", "sh", "zsh", "dash", "ksh"}
PREFIX_COMMANDS = {"env", "command", "exec", "nohup", "time", "nice", "xargs", "builtin"}
WRAPPER = "scripts/security-safe-test.sh"


def block(reason: str, detail: str) -> None:
    sys.stderr.write(
        f"{MARKER}: this action {reason}.\n"
        f"Detail: {detail}\n"
        "Do not work around this guard. Stop and ask the user to perform the "
        "operation manually against a confirmed disposable target, if at all.\n"
    )
    sys.exit(2)


def split_segments(command: str) -> list[str]:
    """Split on unquoted ; & | newline, $( and backticks."""
    segments: list[str] = []
    current: list[str] = []
    quote = ""
    i = 0
    while i < len(command):
        ch = command[i]
        if quote:
            if ch == "\\" and quote == '"' and i + 1 < len(command):
                current.append(command[i:i + 2])
                i += 2
                continue
            if ch == quote:
                quote = ""
            current.append(ch)
        elif ch in ("'", '"'):
            quote = ch
            current.append(ch)
        elif ch in ";&|\n`" or command.startswith("$(", i) or ch == "(" or ch == ")":
            segments.append("".join(current))
            current = []
            if command.startswith("$(", i):
                i += 1
        else:
            current.append(ch)
        i += 1
    segments.append("".join(current))
    return [s.strip() for s in segments if s.strip()]


def words(segment: str) -> list[str]:
    try:
        return shlex.split(segment, posix=True)
    except ValueError:
        return segment.split()


def first_program(tokens: list[str]) -> tuple[str, list[str]]:
    """Skip VAR=value assignments and harmless prefix commands."""
    idx = 0
    while idx < len(tokens):
        tok = tokens[idx]
        if re.match(r"^[A-Za-z_][A-Za-z0-9_]*=", tok):
            idx += 1
            continue
        name = os.path.basename(tok)
        if name in PREFIX_COMMANDS:
            idx += 1
            while idx < len(tokens) and tokens[idx].startswith("-"):
                idx += 1
            continue
        return name, tokens[idx + 1:]
    return "", []


def check_bash(command: str, depth: int = 0) -> None:
    for pattern, reason in TEXT_RULES:
        if pattern.search(command):
            block(reason, command)

    segments = split_segments(command)

    if WRAPPER in command and (len(segments) != 1 or depth > 0):
        block("chains the safe test wrapper with other commands", command)

    for segment in segments:
        tokens = words(segment)
        program, args = first_program(tokens)
        if not program:
            if any(os.path.basename(t) == "env" for t in tokens):
                block("may print environment secrets", segment)
            continue

        if (program in {"set", "declare", "typeset"} and not args) or (program == "export" and (not args or "-p" in args)):
            block("may print environment secrets", segment)

        if program in DB_CLIENTS:
            block("starts a database/Redis client", segment)

        if program in TEST_RUNNERS or (program in {"php", "php8.3", "php8.4"} and args and (
                os.path.basename(args[0]) in TEST_RUNNERS
                or (os.path.basename(args[0]) == "artisan" and len(args) > 1 and args[1] == "test"))):
            block("runs PHPUnit/Pest directly; use scripts/security-safe-test.sh", segment)

        if program == "artisan" and args and args[0] == "test":
            block("runs PHPUnit directly; use scripts/security-safe-test.sh", segment)

        if program == "rm":
            targets = [a for a in args if not a.startswith("-")]
            for target in targets:
                norm = target.rstrip("/")
                if re.search(r"(^|/)(database|storage|bootstrap/cache|\.git)(/|$)", norm + "/") or \
                        re.search(r"\.(sqlite3?|db|sql|dump)$", norm, re.I):
                    block("deletes database, storage or repository files", segment)

        if program in SHELLS or program == "eval":
            # Inspect inline scripts passed with -c (or eval).
            inner = None
            if program == "eval":
                inner = " ".join(args)
            elif "-c" in args:
                pos = args.index("-c")
                if pos + 1 < len(args):
                    inner = args[pos + 1]
            if inner and depth < 3:
                check_bash(inner, depth + 1)


def path_from(tool_input: dict) -> str:
    for key in ("file_path", "notebook_path", "path"):
        value = tool_input.get(key)
        if isinstance(value, str) and value:
            return value
    return ""


def check_path(path: str, tool: str) -> None:
    normalized = path.replace("\\", "/")
    if ENV_FILE.search(normalized) or re.search(r"(^|/)\.env$", normalized):
        block(f"uses {tool} on a .env file", path)
    for pattern, reason in SENSITIVE_PATHS:
        if pattern.search(normalized):
            block(f"uses {tool} on a protected path ({reason})", path)
    if tool in {"Edit", "MultiEdit", "Write", "NotebookEdit"} and PROTECTED_CONFIG.search(normalized):
        block("edits the Claude safety settings or hooks", path)


def is_repo_wide(path: str) -> bool:
    if not path:
        return True
    root = os.environ.get("CLAUDE_PROJECT_DIR", "")
    norm = os.path.normpath(path)
    return norm in {".", "./", "/"} or (root and os.path.normpath(root) == norm)


def main() -> None:
    raw = sys.stdin.read()
    try:
        payload = json.loads(raw)
    except (json.JSONDecodeError, ValueError):
        block("could not be inspected (malformed hook payload)", raw[:200])
        return

    tool = payload.get("tool_name") or ""
    tool_input = payload.get("tool_input") or {}
    if not isinstance(tool_input, dict):
        block("could not be inspected (unexpected tool input)", str(tool_input)[:200])

    if tool == "Bash":
        command = tool_input.get("command") or ""
        if command.strip():
            check_bash(command)
        sys.exit(0)

    if tool in {"Read", "Edit", "MultiEdit", "Write", "NotebookEdit"}:
        path = path_from(tool_input)
        if path:
            check_path(path, tool)
        sys.exit(0)

    if tool == "Grep":
        path = path_from(tool_input)
        if path:
            check_path(path, tool)
        glob = str(tool_input.get("glob") or "")
        if ".env" in glob and ".env.example" not in glob:
            block("searches .env files", glob)
        if SECRET_SEARCH.search(str(tool_input.get("pattern") or "")) and is_repo_wide(path):
            block("searches the whole repository for secret-looking values (scope it to app/, config/, etc.)",
                  str(tool_input.get("pattern")))
        sys.exit(0)

    if tool == "Glob":
        pattern = str(tool_input.get("pattern") or "")
        if re.search(r"\.env(?!\.example)", pattern):
            block("lists .env files", pattern)
        path = path_from(tool_input)
        if path:
            check_path(path, tool)
        sys.exit(0)

    sys.exit(0)


if __name__ == "__main__":
    main()
