# NextPlay Security QA and Improvement Package

This package contains the initial source-based security assessment, QA process, roadmap, acceptance criteria, operations runbook, reference map, AI governance rules, and a Claude Code defense-in-depth guard.

## Files

- `CLAUDE.md` — active Claude Code task and mandatory workflow.
- `AGENTS.md` — rules for Claude, Codex, GPT-based agents and human contributors.
- `docs/security/NEXTPLAY_SECURITY_ASSESSMENT.md` — archive-based initial findings and limitations.
- `docs/security/NEXTPLAY_SECURITY_QA_PLAN.md` — staged security QA and negative test matrix.
- `docs/security/NEXTPLAY_SECURITY_IMPROVEMENT_ROADMAP.md` — prioritized work plan and implementation guidance.
- `docs/security/NEXTPLAY_SECURITY_ACCEPTANCE_CRITERIA.md` — pass/fail security gates.
- `docs/security/NEXTPLAY_SECURITY_OPERATIONS_RUNBOOK.md` — production hardening, backups, incident handling and rotation procedures.
- `docs/security/NEXTPLAY_SECURITY_REFERENCE_MAP.md` — project-specific file and test map.
- `docs/security/SECURITY_FINDING_TEMPLATE.md` — repeatable finding record.
- `docs/security/AI_SECURITY_GOVERNANCE.md` — safe AI-assisted development governance.
- `docs/security/NEXTPLAY_SECURITY_THREAT_MODEL.md` — protected assets, actors, trust boundaries and threat scenarios.
- `docs/security/NEXTPLAY_ASVS_TEST_MAPPING.md` — maps NextPlay tests and acceptance IDs to ASVS verification themes.
- `docs/security/NEXTPLAY_SECURITY_FINDINGS_REGISTER.md` — initial findings register with severity, confidence and verification actions.
- `docs/security/START_SECURITY_AUDIT_PROMPT.md` — ready-to-paste instructions for Claude Code, Codex or another coding agent.
- `.claude/settings.json` — project-level Claude deny rules and PreToolUse hook configuration.
- `.claude/hooks/security_guard.py` — blocks common secret-file and destructive operations.
- `scripts/security-safe-test.sh` — test wrapper that forces SQLite `:memory:` and isolated cache paths.
- `tests/security/test_security_guard.py` — dependency-free smoke tests for the guard.

## Installation

1. Back up the current root `CLAUDE.md` and `AGENTS.md` and inspect any existing `.claude/settings.json` before merging. Do not blindly overwrite project-specific settings or other existing hooks.
2. Copy the package contents into the actual NextPlay project root, preserving the directory structure. Merge `.claude/settings.json` with existing settings if a file already exists.
3. Ensure the hook and script executable bits are retained (`chmod 755 .claude/hooks/security_guard.py scripts/security-safe-test.sh`).
4. In Claude Code desktop, open/reopen the project so the project settings are loaded. Keep normal permission prompts enabled; do not enable bypass-permissions mode.
5. Run `python3 tests/security/test_security_guard.py` from the project root. This test does not boot Laravel, access a database, inspect `.env`, or run destructive operations.
6. Ask Claude to verify the hook is loaded and summarize security assets without reading secret values.

## Important limitations

- Claude settings and hooks are defense in depth, not an OS security boundary. A script or alternate tool may bypass command-string inspection.
- File permissions such as `chmod 600 .env` protect against other OS users, but do not prevent a process running as the same user from reading the file.
- The strongest control is to keep production secrets and production database credentials outside the coding workspace and outside the agent's OS identity. Use separate dev/test credentials and least-privilege database users.
- The safe test wrapper isolates Laravel's database to SQLite memory and overrides cached config paths. It does not prevent test code from making network calls or writing arbitrary files; review the selected tests and mock all external services.
- This package does not configure production infrastructure, rotate credentials, perform a live penetration test, or certify PCI DSS / OWASP ASVS compliance.
- The original archive did not include installed Composer/Node dependencies. Runtime Laravel QA must be performed in the actual repository by an authorized operator after Stage 0 passes.
