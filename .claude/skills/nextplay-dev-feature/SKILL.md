---
name: nextplay-dev-feature
description: "NextPlay Dev - Develop a new feature (also backend, API integration, security and database tasks): analysis, plan, approvals, tests, review, independent QA."
disable-model-invocation: true
argument-hint: "[issue number] [backend|api_integration|security|database]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, ToolSearch, mcp__github__list_issues, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git remote get-url origin), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Develop a new feature (also backend, API integration, security and database tasks): analysis, plan, approvals, tests, review, independent QA.

Request: `$ARGUMENTS`

Run the central orchestrator workflow in `.claude/skills/nextplay-dev/SKILL.md` (`/nextplay-dev`) for this request, with the task type preselected as **feature**. Do not create a separate process, agent or state: use the same `dev/config/dev-run.py` controller, the same `nextplay-developer`, `nextplay-code-reviewer` and `website-qa` agents, and every GitHub, approval, commit, push and closure gate in it. Read `dev/config/task-types.md`.

- Still classify the issue (`dev-run.py classify`). If its content points to a different type, or the scope is unclear, show the conflict and ask the user before `set-type --type feature`.
- If the request has no issue number, list open issues read-only and ask which one.
- Type `feature` by default; use `backend`, `api_integration`, `security` or `database` when the classification says so. No defect reproduction is needed for a genuinely new feature. Define measurable acceptance criteria, inspect the architecture (tables, models, controllers, services, routes, APIs, frontend), list dependencies and risks, show the plan, then `plan-approve` and a `change-approval` for every schema, dependency, architecture or integration change (with rollback). Test only in isolated in-memory databases and sandbox credentials. Add automated tests for success, failure and edge cases, then propose QA checklist additions for the user's approval. QA: new-feature functional scope, then regression (API or authorization scopes where the type says so).
