---
name: nextplay-dev-resume
description: "NextPlay Dev - Resume an interrupted development run from its recorded state, after re-checking the repository, the code fingerprint and the GitHub status."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git fetch origin*), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Resume a development run

Run id (optional): `$ARGUMENTS`

1. `dev-run.py resume` and `show <run>`. Report phase, status, blockers, notes (branch changed; code changed since QA, which voids QA and approval; pushed but not finalized) and the recorded GitHub status history.
2. `dev-run.py sync-check --fetch` (follow `/nextplay-dev-sync`; stop on diverged or dirty-and-behind). Read the issue's current GitHub status and compare it with the run's `issue_status.current`; if someone else changed it, show both and ask. Never reopen an issue closed by someone else.
3. Never trust a recorded result without re-checking the code: compare `dev-run.py fingerprint` with `qa.verified_fingerprint` and the last QA authorization. A mismatch means repeating tests, review and QA.
3a. V3: `dev-run.py publish-next <run>` names the next publication step from the recorded state; continue from exactly that step, and check `auth-config check` (an expired, revoked or changed standing authorization means manual approval).
4. Continue at the first unmet step of `/nextplay-dev`, in this order: sync, implementation, tests, review, In review, QA authorization, QA, approval, commit and push, `/nextplay-dev-finalize`. Ask the user before resuming work.
5. Publication resumes at the first missing step recorded in the state (evidence manifest, selection, upload URLs, comment, Done): `/nextplay-dev-finalize` never repeats a commit, a recorded comment or a verified status change. Evidence or approval voided by a code change must be rebuilt.
6. A run in `needs_fix` returns to the developer; `blocked` needs the user's decision; `abandoned` or `done` cannot be resumed. Repeat the unfinished GitHub steps only after reading GitHub to see what already happened (a status or comment may already exist).
