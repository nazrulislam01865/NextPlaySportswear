---
name: nextplay-dev-design
description: "NextPlay Dev - Implement an approved new design or UI/UX improvement from the reference files, only in the authorized sections."
disable-model-invocation: true
argument-hint: "[issue number] [ui_ux]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, ToolSearch, mcp__github__list_issues, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git remote get-url origin), Bash(git rev-parse*), Bash(git ls-remote origin *), Bash(git merge-base*), Bash(curl -s *)
---

# Implement an approved new design or UI/UX improvement from the reference files, only in the authorized sections.

Request: `$ARGUMENTS`

Run the central orchestrator workflow in `.claude/skills/nextplay-dev/SKILL.md` (`/nextplay-dev`) for this request, with the task type preselected as **design**. Do not create a separate process, agent or state: use the same `dev/config/dev-run.py` controller, the same `nextplay-developer`, `nextplay-code-reviewer` and `website-qa` agents, and every GitHub, approval, commit, push and closure gate in it. Read `dev/config/task-types.md`.

- Still classify the issue (`dev-run.py classify`). If its content points to a different type, or the scope is unclear, show the conflict and ask the user before `set-type --type design`.
- If the request has no issue number, list open issues read-only and ask which one.
- Use type `design` for a new design from reference files, `ui_ux` for an improvement of existing screens (the user chooses). Retrieve the references from the issue; if one is missing or inaccessible ask the user, never invent it. Record `design_reference` with `--path` for each file, then authorized sections, design-system analysis and reusable components; show the plan and get `plan-approve`. Implement only the authorized sections; keep functionality and business logic unchanged; reuse centralized typography, spacing and colours; check desktop, laptop, tablet and mobile (`responsive_check`). QA: visual/responsive scope via `website-qa`, then regression; compare against the reference and save screenshots (`reference_comparison`, `screenshot_evidence`).
