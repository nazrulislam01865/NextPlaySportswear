#!/usr/bin/env python3
"""PreToolUse guard for NextPlay.

Blocks Bash commands that reference .env files, run destructive Laravel
database commands, run destructive SQL, delete database files, weaken file
protection, or run the test suite against the cached (real MySQL) config.

Reads the hook JSON payload on stdin. Exit 0 = allow, exit 2 = block (the
message on stderr is shown to Claude). Standard library only.

See docs/security/NEXTPLAY_CLAUDE_DATABASE_AND_ENV_SECURITY.md.
"""

import json
import os
import re
import sys

PROJECT_ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

# Patterns are matched case-insensitively against the full command text.
RULES = [
    # .env files (but allow the intentionally safe .env.example).
    (r"(^|[\s'\"=/<>|;&(])\.env(?!\.example\b)(\.[\w.-]+)?(?=$|[\s'\"|;&)<>])",
     "references a .env file (secrets must never be read, copied, or edited)"),
    (r"\b(printenv|phpinfo\s*\()", "may print environment secrets"),
    (r"(^|[;&|]\s*)env\s*($|[;&|])", "may print environment secrets"),
    (r"artisan\s+(config:show|env\b|env:decrypt|env:encrypt)", "may reveal environment secrets"),

    # Destructive Artisan database commands.
    (r"artisan\s+(migrate:(fresh|refresh|reset|rollback)|db:(wipe|seed)|schema:(drop|dump\s+--prune)|migrate\s+.*--seed)",
     "runs a destructive Artisan database command"),

    # Destructive SQL.
    (r"\bdrop\s+(table|database|schema|view|index)\b", "contains SQL DROP"),
    (r"\btruncate\s+(table\s+)?\w", "contains SQL TRUNCATE"),
    (r"\bdelete\s+from\b", "contains SQL DELETE FROM"),
    (r"\bmysqladmin\b.*\bdrop\b", "drops a database via mysqladmin"),

    # Database files.
    (r"\brm\b[^;&|]*\.(sqlite3?|db|sql|dump)\b", "deletes a database or dump file"),
    (r"\brm\b[^;&|]*\bdatabase/", "deletes files under database/"),

    # Weakening protection.
    (r"\b(chmod|chflags|sudo)\b", "changes file protection or escalates privileges"),
    (r"\.claude/(settings(\.local)?\.json|hooks/)", "touches the Claude safety settings or hook"),
]

TEST_RUN = re.compile(r"(artisan\s+test\b|vendor/bin/(phpunit|pest)\b|(^|[\s;&|])phpunit\b)", re.IGNORECASE)


def block(reason: str, command: str) -> None:
    sys.stderr.write(
        "SAFETY BLOCK (NextPlay database/.env guard): this command "
        f"{reason}.\nCommand: {command}\n"
        "Do not work around this guard. Stop and ask the user to run the "
        "operation manually against a confirmed disposable target, if at all.\n"
    )
    sys.exit(2)


def main() -> None:
    try:
        payload = json.load(sys.stdin)
    except (json.JSONDecodeError, ValueError):
        sys.exit(0)

    if payload.get("tool_name") != "Bash":
        sys.exit(0)

    command = (payload.get("tool_input") or {}).get("command") or ""
    if not command.strip():
        sys.exit(0)

    for pattern, reason in RULES:
        if re.search(pattern, command, re.IGNORECASE):
            block(reason, command)

    # bootstrap/cache/config.php points at the developer's real MySQL database;
    # RefreshDatabase would wipe it. Require the cache to be bypassed.
    cached_config = os.path.join(PROJECT_ROOT, "bootstrap", "cache", "config.php")
    if TEST_RUN.search(command) and os.path.exists(cached_config) and "APP_CONFIG_CACHE=" not in command:
        block(
            "runs tests while bootstrap/cache/config.php (real MySQL) is cached; "
            "prefix it with APP_CONFIG_CACHE=/tmp/nextplay-none.php "
            "APP_ROUTES_CACHE=/tmp/nextplay-none-r.php",
            command,
        )

    sys.exit(0)


if __name__ == "__main__":
    main()
