---
name: nextplay-dev-enhance
description: "NextPlay Dev - Enhance an existing feature (also code refactoring): document current behaviour, keep compatibility, targeted and regression QA."
disable-model-invocation: true
argument-hint: "[issue number] [refactor]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, ToolSearch, mcp__github__list_issues, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git remote get-url origin), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Enhance an existing feature (also code refactoring): document current behaviour, keep compatibility, targeted and regression QA.

Request: `$ARGUMENTS`

Run the central orchestrator workflow in `.claude/skills/nextplay-dev/SKILL.md` (`/nextplay-dev`) for this request, with the task type preselected as **enhance**. Do not create a separate process, agent or state: use the same `dev/config/dev-run.py` controller, the same `nextplay-developer`, `nextplay-code-reviewer` and `website-qa` agents, and every GitHub, approval, commit, push and closure gate in it. Read `dev/config/task-types.md`.

- Still classify the issue (`dev-run.py classify`). If its content points to a different type, or the scope is unclear, show the conflict and ask the user before `set-type --type enhance`.
- If the request has no issue number, list open issues read-only and ask which one.
- Type `enhance` by default, `refactor` for a pure restructuring (needs behaviour-baseline tests that pass before and after, and a plan approval). Record `current_behaviour` and `backward_compatibility` first. Implement inside the existing architecture. QA: targeted module scope, then regression.
