---
name: nextplay-dev-cancel
description: "NextPlay Dev - Cancel an unfinished development run. Keeps every local change and commit; nothing is reverted or deleted."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: AskUserQuestion, Bash(python3 dev/config/dev-run.py list*), Bash(python3 dev/config/dev-run.py show *), Bash(python3 dev/config/dev-run.py cancel *), Bash(python3 qa/config/qa-run.py status)
---

# Cancel a run

Run id (optional): `$ARGUMENTS`

1. Show the run (`show`): issue, status, modified files, whether anything is committed or pushed, and its recorded GitHub status. If a QA run is active (`qa-run.py status`), tell the user to let it finish or close it through `/qa`; do not touch it.
2. Ask the user to confirm, in words that make clear what happens: the run is marked `abandoned`; **source changes, commits, the GitHub status and QA reports stay exactly as they are**.
3. `dev-run.py cancel <run> --reason "<user's reason>"`. Never run `git reset`, `checkout`, `stash`, `clean`, `restore` or delete files, and never push or comment on GitHub.
4. Tell the user the issue still shows its last GitHub status (for example In progress), that the working tree still contains the changes, and that `/nextplay-dev-issue-status` can move the status afterwards if they want it changed. A new run can start now.
