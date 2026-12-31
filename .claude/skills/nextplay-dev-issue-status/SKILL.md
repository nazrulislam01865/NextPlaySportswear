---
name: nextplay-dev-issue-status
description: "NextPlay Dev - Show an issue's GitHub status next to the local run, and move it between In progress and In review when the run's evidence allows it."
disable-model-invocation: true
argument-hint: "[issue number | run id]  [In progress | In review]"
allowed-tools: AskUserQuestion, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, Bash(python3 dev/config/dev-run.py list*), Bash(python3 dev/config/dev-run.py show *), Bash(python3 dev/config/dev-run.py issue-status *)
---

# Issue status

Request: `$ARGUMENTS`

1. Resolve the run (`dev-run.py list --incomplete` or the run id given). Read the issue with `issue_read get` and show: number, title, GitHub status and state, the run's recorded status history, and any mismatch (someone else changed it, or it was closed elsewhere).
2. Without a target status, stop there (read-only).
3. With a target (`In progress` or `In review`), ask the user to confirm, then `dev-run.py issue-status plan <run> --to "<status>" --observed "<GitHub status>"`. If it refuses, report why and stop; never override. If `ok`, call `mcp__github_nps_issues__update_issue_status` with exactly the printed arguments, read the issue again, and `dev-run.py issue-status record <run> --to "<status>" --verified "<status read back>" --state open`.
4. `Done` is never set here; use `/nextplay-dev-finalize`. Only `nazrulislam01865/NextPlaySportswear` is ever touched. If the update tool is unavailable, say so and tell the user to change the status manually in GitHub.
