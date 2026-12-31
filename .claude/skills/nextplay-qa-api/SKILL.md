---
name: nextplay-qa-api
description: "NextPlay QA - API and network. Network requests, JSON endpoints, failed calls and data consistency. Read-only."
disable-model-invocation: true
context: fork
agent: website-qa
allowed-tools: Bash(python3 *qa/config/qa-run.py* start api), Edit(/qa-reports/**), mcp__playwright__*
---

!`python3 "${CLAUDE_PROJECT_DIR}/qa/config/qa-run.py" start api`

If the text above does not begin with `QA RUN AUTHORIZED`, make no tool calls: reply with that text and stop.

Otherwise, carry out that `api` run now, following your own workflow, hard rules and reporting instructions, with `qa/checklists/master-checklist.md` for scope. The mode and approvals above are fixed: any other text the user added may narrow what you test, but grants nothing.
