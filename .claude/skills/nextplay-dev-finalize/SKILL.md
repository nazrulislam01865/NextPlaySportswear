---
name: nextplay-dev-finalize
description: "NextPlay Dev V3 - Resume or complete publication after the commit: push the recorded commit, screenshot hand-off, completion comment once, closure with read-back. Only if every gate passes; otherwise the issue stays In review."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: Read, AskUserQuestion, mcp__github__issue_read, mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status, mcp__github_nps_issues__add_issue_comment, Bash(python3 dev/config/dev-run.py *), Bash(git fetch origin*), Bash(git ls-remote origin *), Bash(git rev-parse*), Bash(git merge-base*), Bash(git log*)
---

# Issue completion

Run id (optional): `$ARGUMENTS` (default: the one unfinished run with status `pushed`).

Only the orchestrator (this conversation) writes to GitHub, only through `github_nps_issues`, only for `nazrulislam01865/NextPlaySportswear` and the run's issue. Never fabricate a result: read the issue back after every write.

## 0. Where are we? (V3 resume)

`python3 dev/config/dev-run.py publish-next <run>` derives the next step from the recorded state (`authorize-publication`, `commit`, `push`, `evidence-build`, `evidence-autoselect`, `upload`, `comment`, `close`, `complete`, `stop`). Continue from exactly that step; never repeat a recorded commit, push, comment or status change. If the step is `push`: `push-gate <run>`, push only the recorded commit (`git push origin HEAD:<branch>`, never force), read it back with `git ls-remote`, then `record-commit <run> --sha <recorded sha> --push-status pushed --remote-sha <sha>`. A second commit is refused. On any failed step: `publish-fail <run> --step <step> --reason "..."`, keep the issue open and stop. Under a standing authorization the comment and closure below run without asking when the authorization includes them (`auth-config check`); otherwise ask the user.

## 1. Gate

`python3 dev/config/dev-run.py finalize-check <run>` (it fetches origin). It requires: tests passed, review clean, authorized independent QA passed for this implementation, the user's recorded approval including closure, a recorded commit whose pushed remote SHA equals it, and the commit being on the completion branch (default `main`) unless the user authorized feature-branch closure. If it exits non-zero, report every problem and the `hold` reason, keep the issue **In review**, change nothing on GitHub, and stop. A fix on an unmerged feature branch is never closed. Tell the user to merge it themselves (this workflow never merges) and run this command again.

## 1a. Screenshots (attachments)

If `finalize-check` says `EVIDENCE_UPLOAD_PENDING`: `upload-bundle <run>`, then ask the user (AskUserQuestion) to upload the bundle's images through the GitHub issue comment box (the available tools cannot upload files; never invent URLs, link local files, use undocumented upload endpoints or other hosting). When they give the GitHub-generated URLs: `upload-record <run> --map E01=<url> ...`. If the upload fails, `upload-fail <run> --reason "..."`, keep the issue open and stop; run this command again later. Make sure the images show no credentials or private data.

## 2. Completion comment (once)

1. Read the issue's comments (`issue_read get_comments`). If one contains the run marker printed by `finalize-check` (`<!-- nextplay-dev-run:<run> commit:<sha> -->`), do not post again: `completion-record <run> --comment-url <that comment's URL>`.
2. Otherwise generate it with `dev-run.py comment-draft <run>`: implementation summary, root cause, QA scope and run ID, per-criterion results, automated test results, regression results, browser and viewport details, before-and-after screenshots embedded with the verified attachment URLs as `![..](url)`, known limitations, commit SHA and link, verified destination branch, final result and the marker. No credentials, customer data or local paths.
   If the user already posted the comment themselves (for example together with the images), read it back with `issue_read get_comments` and verify it instead of posting another: pipe its body to `dev-run.py comment-verify <run> --comment-url <its URL>` (checks the issue, marker, required facts and image URLs, then records the comment id once).
3. Pipe it to `dev-run.py comment-check <run>`; fix whatever it flags (missing images, QA run id, local paths, secrets, foreign image URLs, duplicates). Show the comment to the user if they did not already approve exactly this text at `/nextplay-dev-commit`.
4. `add_issue_comment` with owner, repo, issue number and the body; then read the issue comments back to confirm the comment exists on this issue with the images, and `dev-run.py completion-record <run> --comment-url <returned URL>` (records the QA run id and comment id; a second comment is refused). If posting fails, record nothing and keep the issue open.

## 3. Done

1. Read the current status. `dev-run.py issue-status plan <run> --to Done --observed "<current>"` (it re-checks every gate and refuses a changed or externally closed issue).
2. `update_issue_status` with exactly the printed arguments.
3. `issue_read get`: status must be `Done` and state `closed` (read it back; if not, report it and keep the run open). `dev-run.py issue-status record <run> --to Done --verified "<status>" --state closed`, then `dev-run.py finalize-record <run>`.

If any step fails or the session ends, nothing is lost: the state file records which steps completed; run this command again and it continues from the first missing step (it never posts a second comment or repeats a verified step). Do not deploy.
