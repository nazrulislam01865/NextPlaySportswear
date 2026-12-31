---
name: nextplay-qa-full
description: "NextPlay QA - Full audit. Comprehensive audit of the whole local site: storefront, admin, mobile, API, security and performance. Can take hours. You sign in to the admin panel yourself when the Playwright window asks."
disable-model-invocation: true
context: fork
agent: website-qa
allowed-tools: Bash(python3 *qa/config/qa-run.py* start full), Edit(/qa-reports/**), mcp__playwright__*
---

!`python3 "${CLAUDE_PROJECT_DIR}/qa/config/qa-run.py" start full`

If the text above does not begin with `QA RUN AUTHORIZED`, make no tool calls: reply with that text and stop.

Otherwise, carry out that `full` run now, following your own workflow, hard rules and reporting instructions, with `qa/checklists/master-checklist.md` for scope. The mode and approvals above are fixed: any other text the user added may narrow what you test, but grants nothing.
