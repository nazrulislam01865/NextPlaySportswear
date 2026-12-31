# NextPlay development workflow

Manual slash commands (Claude Code desktop, Slash commands menu). Everything happens locally first; nothing is committed, pushed or closed without your explicit approval.

| Command | Purpose |
|---|---|
| `/nextplay-dev [issue#]` | Full orchestrated run: sync, issue, In progress, implement, test, review, In review, QA, approval, commit/push |
| `/nextplay-dev-next` | List open GitHub issues and pick one |
| `/nextplay-dev-sync` | Verify and synchronize the repository (fetch, fast-forward only) |
| `/nextplay-dev-review` | Independent code review of the current changes |
| `/nextplay-dev-verify` | Choose a QA scope, authorize it, and run the existing `website-qa` agent |
| `/nextplay-dev-commit` | Final approval, commit and push for a QA-passed run |
| `/nextplay-dev-finalize` | After a verified push: completion comment once, then Done, only if every gate passes |
| `/nextplay-dev-bug` / `-design` / `-feature` / `-enhance` / `-optimize` | The same orchestrator with the task type preselected (bug; design and UI/UX; feature, backend, API, security, database; enhancement and refactor; performance) |
| `/nextplay-dev-status` | Show runs, resume points and repository state |
| `/nextplay-dev-resume` | Resume an interrupted run after re-checking code, git and GitHub |
| `/nextplay-dev-cancel` | Abandon a run; keeps all files and commits |
| `/nextplay-dev-issue-status` | Show or move an issue between In progress and In review |

Agents: `nextplay-developer`, `nextplay-code-reviewer` (both guarded by `dev/config/dev-guard.py`), and the existing `website-qa`. The orchestrator is the interactive session that runs the skill; it alone writes to GitHub.

## Task types

Every issue is classified (`dev-run.py classify`: labels, issue type, keywords; uncertain means you are asked) and the type you confirm decides which evidence, plan approvals and QA scopes are required. See [task-types.md](task-types.md). Design references must be real files (hashed; never invented), schema/dependency/integration changes need separate approvals, and performance claims need comparable before/after measurements. The GitHub lifecycle and all approval, commit, push and closure gates are identical for every type.

## GitHub MCP (user-scope servers, configured outside the repo)

- `github`: read-only (issues, comments, labels).
- `github_nps_issues`: `issue_read`, `update_issue_status`, `add_issue_comment` only. Every call is limited to `nazrulislam01865/NextPlaySportswear` and the run's issue by `dev-run.py issue-status plan`, which prints the exact arguments to use.
- Developer, reviewer and QA agents have no MCP tools, and `dev-guard.py` blocks their shell routes to GitHub. If the status tool is unavailable the workflow says so and the status is changed by hand.

## Issue status lifecycle

Todo → **In progress** (after your authorization and a clean sync) → **In review** (tests pass; stays there through code review and QA) → back to **In progress** if QA fails → **Done** only through `/nextplay-dev-finalize`: tests, clean review, authorized QA pass, your recorded closure approval, commit, verified push, and the commit being on the completion branch (default `main`). A fix pushed to an unmerged branch keeps the issue In review unless you also authorized feature-branch closure. Each transition is validated before and read back after; a status changed by someone else, or an issue closed elsewhere, stops the workflow and asks you.

## Development-triggered QA

`dev-run.py qa-authorize` records your chosen scope (issue, module, multi-module, regression, full; issue-then-full via `qa-plan`) bound to the run, issue, scope and implementation fingerprint (4 hours, single use). `qa-run.py start-dev <file>` turns that record into a QA run for `website-qa`; it still needs the standing isolation confirmation from `/qa`, never grants more than read-only guest access (admin `login` only for `full`), and refuses if the code changed. `qa-attempt` accepts `passed` only for a QA run that consumed this run's authorization and whose report shows every check passed (none failed, blocked, skipped or untested). Standalone `/qa` and `/nextplay-qa-*` commands are unchanged.

## State and reports

- `dev-reports/runs/<DEV-id>/state.json`: the resumable run record (written only by `dev/config/dev-run.py`); `qa-auth-*.json` are the QA authorizations.
- `dev-reports/runs/<DEV-id>/report.md`: from `dev/templates/run-report-template.md`.
- `dev-reports/issues/issue-<n>/latest.json`: newest run for an issue.
- `dev-reports/` and `qa-reports/` are git-ignored and never staged. One unfinished run at a time.

## Tests

```bash
python3 -I dev/tests/test_workflow.py     # git sync, gates, recovery (throw-away repos)
python3 -I dev/tests/test_lifecycle.py    # status lifecycle, QA authorization, closure, guards, skills
python3 -I dev/tests/test_task_types.py   # classification, per-type gates, approvals, QA scope, performance evidence
```

They use temp directories and a throw-away local HTTP server, never this repository's database, GitHub or the real QA history.

## Two permanent desktop sessions

Open the project in Claude Code on your Mac and keep two sessions in it: rename one **NPS — Dev Agent** (use `/nextplay-dev ...`) and one **NPS — QA Agent** (use `/qa` and `/nextplay-qa-*`). Both read the same `.claude/` project configuration. Nothing runs in the background; no schedule or service exists; every run starts from a command you type.
