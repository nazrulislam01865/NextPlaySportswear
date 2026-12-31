---
name: nextplay-dev-optimize
description: "NextPlay Dev - Optimize performance with measured before/after evidence, no functional or visual change, performance and regression QA."
disable-model-invocation: true
argument-hint: "[issue number]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, ToolSearch, mcp__github__list_issues, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git remote get-url origin), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Optimize performance with measured before/after evidence, no functional or visual change, performance and regression QA.

Request: `$ARGUMENTS`

Run the central orchestrator workflow in `.claude/skills/nextplay-dev/SKILL.md` (`/nextplay-dev`) for this request, with the task type preselected as **performance**. Do not create a separate process, agent or state: use the same `dev/config/dev-run.py` controller, the same `nextplay-developer`, `nextplay-code-reviewer` and `website-qa` agents, and every GitHub, approval, commit, push and closure gate in it. Read `dev/config/task-types.md`.

- Still classify the issue (`dev-run.py classify`). If its content points to a different type, or the scope is unclear, show the conflict and ask the user before `set-type --type performance`.
- If the request has no issue number, list open issues read-only and ask which one.
- Collect a baseline first: `dev-run.py measure <run> --phase before --metric M --value V --unit U --direction lower|higher --conditions "..."`. Find the actual bottleneck, optimize narrowly, then measure `--phase after` under identical conditions. Never claim an improvement unless `profile` reports `improved` for a comparable pair; report unchanged or regressed results honestly. QA: performance scope, then regression.
