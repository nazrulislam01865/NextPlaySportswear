---
name: nextplay-dev-status
description: "NextPlay Dev - Show development runs, where each stopped, and repository state. Read-only."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: mcp__github__issue_read, Bash(python3 dev/config/dev-run.py list*), Bash(python3 dev/config/dev-run.py show *), Bash(python3 dev/config/dev-run.py resume), Bash(python3 dev/config/dev-run.py status-report*), Bash(python3 dev/config/dev-run.py publish-next *), Bash(python3 dev/config/dev-run.py auth-config show), Bash(python3 dev/config/dev-run.py auth-config check), Bash(python3 dev/config/dev-run.py sync-check), Bash(python3 qa/config/qa-run.py status), Bash(git status*), Bash(git log*)
---

# Development status

Requested run: `$ARGUMENTS`

Read-only; change nothing.

1. Run `python3 dev/config/dev-run.py resume`. For each open run show: issue, phase, status, blockers and the `notes` (branch changed, code changed since QA passed).
2. If a run id was given, run `show <id>` and summarize: baseline SHA, sync status, root cause, modified files, tests, review rounds, QA attempts (`used / max`), approval, commit and push.
3. Run `python3 dev/config/dev-run.py sync-check` (no fetch) and `python3 qa/config/qa-run.py status`; report the repository state and whether a QA run or standing QA confirmation is active.
4. Include the evidence state: baseline recorded, manifest verified, selected screenshots, upload status (`EVIDENCE_UPLOAD_PENDING`), dashboard approved, comment id, issue closure result.
5. V3: `dev-run.py status-report [run]` gives the logical stage (Development, Code review and QA, Verified, Publication, Done, blocked), the impact scope and risk, the next publication step (`publish-next`) and whether the standing authorization is usable (`auth-config check`). Report them; never change them.
6. For each open run state the next action: `needs_fix` → return to the developer; `qa_pending` → run `/nextplay-dev-verify`; `qa_passed` → `/nextplay-dev-commit`; `blocked` → blocker report; `push_failed` → report, never retry with force. Resuming is done with `/nextplay-dev resume <run id>`.
