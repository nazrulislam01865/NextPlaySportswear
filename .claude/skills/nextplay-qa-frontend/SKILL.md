---
name: nextplay-qa-frontend
description: "NextPlay QA - Storefront. Functional testing of the storefront as a guest: catalogue, product options, pricing, currencies, cart, checkout access and login pages. Read-only."
disable-model-invocation: true
context: fork
agent: website-qa
allowed-tools: Bash(python3 *qa/config/qa-run.py* start frontend), Edit(/qa-reports/**), mcp__playwright__*
---

!`python3 "${CLAUDE_PROJECT_DIR}/qa/config/qa-run.py" start frontend`

If the text above does not begin with `QA RUN AUTHORIZED`, make no tool calls: reply with that text and stop.

Otherwise, carry out that `frontend` run now, following your own workflow, hard rules and reporting instructions, with `qa/checklists/master-checklist.md` for scope. The mode and approvals above are fixed: any other text the user added may narrow what you test, but grants nothing.
