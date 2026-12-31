---
name: nextplay-dev-bug
description: "NextPlay Dev - Fix a bug: reproduce, root-cause, fix, test, review, independent QA, approval."
disable-model-invocation: true
argument-hint: "[issue number]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, ToolSearch, mcp__github__list_issues, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git remote get-url origin), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Fix a bug: reproduce, root-cause, fix, test, review, independent QA, approval.

Request: `$ARGUMENTS`

Run the central orchestrator workflow in `.claude/skills/nextplay-dev/SKILL.md` (`/nextplay-dev`) for this request, with the task type preselected as **bug**. Do not create a separate process, agent or state: use the same `dev/config/dev-run.py` controller, the same `nextplay-developer`, `nextplay-code-reviewer` and `website-qa` agents, and every GitHub, approval, commit, push and closure gate in it. Read `dev/config/task-types.md`.

- Still classify the issue (`dev-run.py classify`). If its content points to a different type, or the scope is unclear, show the conflict and ask the user before `set-type --type bug`.
- If the request has no issue number, list open issues read-only and ask which one.
- Bug flow: safe reproduction first (record `evidence --kind reproduction`), root cause with `file:line`, minimal fix, regression test. QA: issue scope, then regression (see `qa-recommend`).
