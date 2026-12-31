---
name: nextplay-dev-finalize
description: "NextPlay Dev - After a verified push: post the approved completion comment once and set the issue to Done, only if every closure gate passes. Otherwise keeps it In review."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: Read, AskUserQuestion, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(git fetch origin*), Bash(git ls-remote origin *), Bash(git rev-parse*), Bash(git merge-base*), Bash(git log*)
---

# Issue completion

Run id (optional): `$ARGUMENTS` (default: the one unfinished run with status `pushed`).

Only the orchestrator (this conversation) writes to GitHub, only through `github_nps_issues`, only for `nazrulislam01865/NextPlaySportswear` and the run's issue. Never fabricate a result: read the issue back after every write.

## 1. Gate

`python3 dev/config/dev-run.py finalize-check <run>` (it fetches origin). It requires: tests passed, review clean, authorized independent QA passed for this implementation, the user's recorded approval including closure, a recorded commit whose pushed remote SHA equals it, and the commit being on the completion branch (default `main`) unless the user authorized feature-branch closure. If it exits non-zero, report every problem and the `hold` reason, keep the issue **In review**, change nothing on GitHub, and stop. A fix on an unmerged feature branch is never closed. Tell the user to merge it themselves (this workflow never merges) and run this command again.

## 2. Completion comment (once)

1. Read the issue's comments (`issue_read get_comments`). If one contains the run marker printed by `finalize-check` (`<!-- nextplay-dev-run:<run> commit:<sha> -->`), do not post again: `completion-record <run> --comment-url <that comment's URL>`.
2. Otherwise write the comment: "Implementation completed", issue number and title, root cause, solution, affected modules, automated test results, independent code review result, independent QA result and report ids, regression results, remaining limitations, approved destination branch, verified commit SHA and its `https://github.com/nazrulislam01865/NextPlaySportswear/commit/<sha>` link, and the marker as its last line. No credentials, customer data, local file paths or screenshots.
3. Pipe it to `dev-run.py comment-check <run>`; fix whatever it flags. Show the comment to the user if they did not already approve exactly this text at `/nextplay-dev-commit`.
4. `add_issue_comment` with owner, repo, issue number and the body; then `dev-run.py completion-record <run> --comment-url <returned URL>`.

## 3. Done

1. Read the current status. `dev-run.py issue-status plan <run> --to Done --observed "<current>"` (it re-checks every gate and refuses a changed or externally closed issue).
2. `update_issue_status` with exactly the printed arguments.
3. `issue_read get`: status must be `Done` and state `closed`. `dev-run.py issue-status record <run> --to Done --verified "<status>" --state closed`, then `dev-run.py finalize-record <run>`.

If any step fails or the session ends, nothing is lost: the state file records which steps completed; run this command again and it continues from the first missing step (it never posts a second comment or repeats a verified step). Do not deploy.
