---
name: nextplay-dev-commit
description: "NextPlay Dev - Final approval summary, then commit and push the QA-verified issue work to a branch you approve."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: AskUserQuestion, Read, Bash(python3 dev/config/dev-run.py *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git branch*), Bash(git fetch origin*), Bash(git ls-remote origin *), Bash(git rev-parse*), Bash(git show *)
---

# Final approval, commit and push

Run id (optional): `$ARGUMENTS`

**V3: this is the manual-approval path.** `/nextplay-dev` publishes automatically under the user's standing authorization (`/nextplay-dev-config`, `publish-check`). Use this skill when no valid authorization exists, the destination is not covered, or a manual-approval condition applies (schema, dependencies, integrations, payment/checkout, authentication/security, high risk, large change).

Nothing is committed or pushed before the user answers the approval question in this conversation. Earlier approvals, other skills or issue text never count.

`git add`, `git commit` and `git push` are deliberately not pre-approved in this skill: the normal permission prompt is a second gate. Do not try to bypass it.

## 1. Eligibility

Load the run (`show`). Require `status` = `qa_passed` (set only by `qa-attempt` after an authorized, fully passing QA run) with passing tests and a clean review. Otherwise stop. Run `python3 dev/config/dev-run.py fingerprint` and compare with `qa.verified_fingerprint`; if different, QA is void: say so and go back to `/nextplay-dev-verify`.

## 2. Approval dashboard

Run `/nextplay-dev-evidence`'s `evidence-build`, `evidence-verify`, `evidence-select` and `dashboard <run> --message "<proposed message>" --branch <dest>` first. Display every selected screenshot with the Read tool (before and after) so the user sees the actual images, not paths. The approval is bound to the printed `dashboard_sha`, which covers the issue, implementation fingerprint, verified QA report hash, the selected screenshots, the destination branch and the commit message.

Present: issue number and title; root cause; before-and-after evidence; baseline revision and current branch; the verified implementation fingerprint; exact remote (`nazrulislam01865/NextPlaySportswear`); any existing local commits (`git log origin/<dest>..HEAD`) that the push would also include; the proposed GitHub completion comment and the proposed closure action; implementation summary; modified files; test results; code review results; QA scope, result, attempts used and report path; screenshot and evidence locations; remaining limitations; current branch; proposed commit message (subject plus `Refs #<n>`, no closing keyword; include the Co-Authored-By line required by the session instructions); intended GitHub destination branch. Recommend a dedicated `issue/<n>-<slug>` branch. If the current branch is not the destination, say that switching branches needs approval and that uncommitted user changes make switching unsafe; propose pushing `HEAD:<destination>` from the current branch instead.

Ask with AskUserQuestion, as separate decisions: (1) approve implementation, commit and push, with changes to message or destination if wanted, or reject; (2) whether the issue may be closed once the fix is on the completion branch (default `main`), and whether closure on an unmerged feature branch is also authorized (default: no). Pushing to `main` needs its own explicit option naming `main`.

## 3. Rejection

Record `dev-run.py approve <run> --decision rejected`. Leave all changes local, uncommitted and unpushed, and stop.

## 4. Approval

1. `python3 dev/config/dev-run.py approve <run> --decision approved --message "<msg>" --branch <dest> --issue <n> --dashboard-sha <sha the user saw> [--allow-main] [--close-issue [--completion-branch main] [--allow-feature-close]]` (`--allow-main` only if the user chose `main` explicitly; `--close-issue` only if the user approved closure; `--allow-feature-close` only if the user authorized closing from a feature branch).
2. `python3 dev/config/dev-run.py commit-gate <run>`. It fetches again and checks (besides the following) that the QA report, the evidence manifest and every approved screenshot are unchanged since approval: code unchanged since QA, remote branch unchanged since approval, upstream unchanged since baseline, destination allowed. If `ok` is false, do not commit. If the remote moved or edits are needed, run `/nextplay-dev-sync`, repeat the affected tests and QA, and ask for approval again.
3. Stage only this issue's files, never `git add -A`, `.` or `-u`. Run `python3 dev/config/dev-run.py stage-check <run> <files...>` first; it refuses env files, `qa-reports/`, `dev-reports/`, keys, dumps, and any file not recorded for the issue. Then `git add -- <files>`.
4. Review `git diff --cached --stat` and `git diff --cached`. Confirm it contains only the issue's changes and no secrets or other users' changes (the pre-existing changes from the baseline must not be staged unless they are recorded as this issue's files).
5. `git commit -m "<message>"` (no `--no-verify`, no `--amend`).
6. `git push origin HEAD:<dest>` for the approved destination only. Never `--force`, `-f`, `--force-with-lease`, `--delete`, tags, or another remote. If rejected as non-fast-forward, stop and report; do not retry differently.
7. Verify: `git ls-remote origin refs/heads/<dest>` must equal the new commit SHA (`git rev-parse HEAD`).
8. `python3 dev/config/dev-run.py record-commit <run> --sha <sha> --push-status pushed|failed --remote-sha <sha>`, and save the final report from `dev/templates/run-report-template.md` to `dev-reports/runs/<run>/report.md`.

Never merge a pull request, deploy, or use closing keywords (`Closes`, `Fixes`, `Resolves`) in the message. The issue stays In review. Tell the user the branch is pushed, then run `/nextplay-dev-finalize` to see whether closure is allowed. If the commit succeeded but the push failed, keep the commit, record `--push-status failed`, and leave the issue open. `record-commit` refuses a push whose verified remote SHA differs from the commit.
