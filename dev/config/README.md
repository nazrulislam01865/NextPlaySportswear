# NextPlay development workflow

Manual slash commands (Claude Code desktop, Slash commands menu). **V3:** `/nextplay-dev <n>` resolves one issue end to end (investigate, fix, review, automatic *targeted* QA, evidence) and publishes (commit, push, comment, closure) **only under the standing authorization you configure once with `/nextplay-dev-config`**. Without a valid authorization, or when a manual-approval condition applies, everything stays local until you approve with `/nextplay-dev-commit`. See [V3](#v3-automatic-issue-resolution-with-targeted-qa).

| Command | Purpose |
|---|---|
| `/nextplay-dev [issue#]` | V3 end-to-end run: safe sync, In progress, root cause, implement, test, independent review, automatic targeted QA, correction loop, evidence, automatic publication under the standing authorization; then stops |
| `/nextplay-dev-config` | Show, set (ask once) or revoke the standing publication authorization |
| `/nextplay-dev-next` | Suggest the next issue (`next-issue`); never starts it |
| `/nextplay-dev-sync` | Verify and synchronize the repository (fetch, fast-forward only) |
| `/nextplay-dev-review` | Independent code review of the current changes |
| `/nextplay-dev-verify` | Choose a QA scope, authorize it, and run the existing `website-qa` agent |
| `/nextplay-dev-commit` | Manual approval, commit and push (when no standing authorization covers the run or a manual-approval condition applies) |
| `/nextplay-dev-evidence` | Baseline (before) evidence, verified screenshot manifest, screenshot selection and the approval dashboard |
| `/nextplay-dev-finalize` | After a verified push: screenshot attachment hand-off, completion comment once, then Done, only if every gate passes; resumes interrupted publication |
| `/nextplay-dev-bug` / `-design` / `-feature` / `-enhance` / `-optimize` | The same orchestrator with the task type preselected (bug; design and UI/UX; feature, backend, API, security, database; enhancement and refactor; performance) |
| `/nextplay-dev-status` | Show runs, resume points and repository state |
| `/nextplay-dev-resume` | Resume an interrupted run after re-checking code, git and GitHub |
| `/nextplay-dev-cancel` | Abandon a run; keeps all files and commits |
| `/nextplay-dev-issue-status` | Show or move an issue between In progress and In review |

Agents: `nextplay-developer`, `nextplay-code-reviewer` (both guarded by `dev/config/dev-guard.py`), and the existing `website-qa`. The orchestrator is the interactive session that runs the skill; it alone writes to GitHub.

## V3: automatic issue resolution with targeted QA

### Workflow

```
/nextplay-dev <n>
  preflight (fetch, fast-forward only a clean behind branch; stop on divergence / conflicts)
  -> issue + classify -> In progress -> reproduce + baseline + verified root cause
  -> nextplay-developer implements -> tests -> nextplay-code-reviewer (read-only, independent)
  -> In review -> impact analysis -> qa-authorize --from-impact -> website-qa (targeted) -> qa-attempt
       | failed: In progress -> fix -> tests -> review -> impact -> QA again (3 failed attempts = blocked, nothing published)
  -> evidence (3-6 real screenshots, hashes, manifest; backend-only: test/API evidence)
  -> publish-check (13 gates + standing authorization) -> approve --standing
  -> commit-gate -> git commit -> record-commit (pending) -> push-gate -> push -> verify remote SHA
  -> screenshots attached (manual hand-off) -> completion comment (once) -> Done + read-back -> final report -> STOP
```

### Targeted QA selection

`dev-run.py impact <run>` maps the changed files and the issue text to pages, shared components, APIs, models, services, business processes, authorization and responsive layouts (`impact_rules` in `project.json`) and produces the required checks: `RC-n` (functional) and `REG-n` (regression), each mandatory or planned. The scope is `issue`, `module` or `multi-module`, never `full`. Examples: a category image change tests category pages, menus that show categories, and the regression areas around them; currency work is high risk and adds the UK/US pricing, cart, checkout, shipping, Stripe test mode, order and invoice processes; backend changes test the affected APIs, models and services. Mandatory checks can be PASS, FAIL or BLOCKED but never NOT APPLICABLE; payment, security, data-integrity and authorization checks are never downgraded; a blocked or unexecuted mandatory check is never PASS. `cases.json` records `AC-n`, `RC-n` and `REG-n` with test ID, requirement, expected, actual, status, evidence. Code changes after QA void QA, evidence and approval (`impact` goes stale).

### Publication safety controls

- Standing authorization: sealed (sha256), expiring, revocable, git-ignored, local only; repository, destination branches, commit, push, comment, closure and manual-approval conditions; `main` needs `--allow-main` plus the user's acknowledgement of deployment consequences. A hand edit invalidates it.
- `publish-check` gates: issue matches, classified, tests passed, review clean, targeted QA passed with every required check, evidence verified, implementation unchanged since QA, remote branch compatible, only the issue's files staged and no overlap with earlier user changes, no protected files, commit message references the issue with no closing keyword, valid authorization, destination authorized, commit and push authorized, no manual-approval condition (schema, dependency, integration, payment/checkout, auth/security, high risk, large change).
- Never force-push, stash, reset, rebase or merge; never deploy; never stage `-A`; a second commit is refused (retries push the recorded SHA); comment and status are never duplicated; every write is read back.
- Failures (`publish-fail`): push, upload, comment or closure failures keep the issue open and are recorded, and `publish-next` / `/nextplay-dev-finalize` resume from the first missing step.
- GitHub has no file-upload tool here, so screenshots need one manual attachment step (`EVIDENCE_UPLOAD_PENDING`); the issue stays open until then. "Verified" maps to GitHub's "In review"; Draft, Backlog, Todo, In progress, In review, Done, Not planned and Duplicate are the only statuses used.

### Enable automatic publication (one time)

1. Run `/nextplay-dev-config` and answer the questions (repository, destination branches such as `issue/*`, commit, push, comment, closure, manual-approval conditions, days). Nothing is configured for you; `main` needs your explicit acknowledgement.
2. Give the standing QA isolation confirmation once through `/qa` (database, mail, payments isolated).
3. Run `/nextplay-dev <issue number>`. Revoke any time with `/nextplay-dev-config revoke`.

### Targeted development vs. full QA

`/nextplay-dev <n>` runs only the impact-based targeted QA. Full website QA never runs automatically: start it yourself with `/nextplay-qa-full` (or the other `/nextplay-qa-*` commands, which are unchanged), or pass your explicit words to `qa-authorize --scope full --explicit-full "..."`.

### Limitations

The seal is tamper-evident, not cryptographic; screenshot upload is manual; closure needs the commit on `main` unless feature-branch closure is authorized; QA needs the `/qa` isolation confirmation; the repository tracks three Python bytecode files (`__pycache__`) that change when scripts run without `-B`; `.claude/settings.json` and hooks were deliberately not modified.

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
python3 -I dev/tests/test_v2.py           # baseline, per-criterion QA, evidence, dashboard approval, comment
python3 -I dev/tests/test_v3.py           # standing authorization, impact/targeted QA, automatic publication, recovery
```

They use temp directories and a throw-away local HTTP server, never this repository's database, GitHub or the real QA history.

## Two permanent desktop sessions

Open the project in Claude Code on your Mac and keep two sessions in it: rename one **NPS — Dev Agent** (use `/nextplay-dev ...`) and one **NPS — QA Agent** (use `/qa` and `/nextplay-qa-*`). Both read the same `.claude/` project configuration. Nothing runs in the background; no schedule or service exists; every run starts from a command you type.

## V2: evidence, per-criterion QA and screenshots

Implemented in `dev/config/dev-v2.py` (loaded by `dev-run.py`; `project.json` `v2.strict`).

1. **Baseline** (`repro-record`, `qa-baseline-authorize` + `qa-run.py start-dev`, `baseline-record`): issue, URLs, steps, expected/actual, browser/viewport, console and network errors, response data, initial revision, "before" screenshots from `website-qa`. An unreproduced issue is never a valid baseline.
2. **Per-criterion results**: `website-qa` writes `cases.json` (test id, requirement `AC-n`, scenario, steps, expected, actual, PASS/FAIL/BLOCKED/NOT APPLICABLE, evidence) and `screenshots.json`; `qa-attempt passed` is refused unless every acceptance criterion has a PASS (or justified N/A) and no mandatory case failed or was blocked. Failed test ids are kept on the attempt; every QA report is retained.
3. **Evidence manifest** (`evidence-build|verify|select`): immutable, SHA-256 hashed snapshots under `dev-reports/runs/<run>/evidence/issue-<n>/<QA run>/`, numbered manifests (issue, QA run, revision, tree fingerprint, file, test, URL, viewport, time, description, hash). Evidence is never overwritten; a change cancels approval.
4. **Dashboard-bound approval** (`dashboard`, `approve --dashboard-sha`): the SHA covers the issue, implementation fingerprint, QA report hash, selected screenshots, destination branch and commit message. `commit-gate` re-checks the QA report, manifest, screenshots, remote and upstream.
5. **Screenshots on GitHub**: the available GitHub tools cannot upload files. `upload-bundle` prepares the images; the user attaches them in the GitHub comment box and gives back the `github.com/user-attachments/assets/<uuid>` URLs (`upload-record`). Until then the status is `EVIDENCE_UPLOAD_PENDING`, no comment is accepted and the issue stays open. `comment-draft`, `comment-check` (images, QA run id, SHA, no local paths) and `comment-verify` (a comment the user posted) record the comment id once.
6. **Lifecycle stages** (`lifecycle plan|record`): QA Failed/Blocked, Ready for Approval, Awaiting Approval and Verified map onto the supported GitHub statuses (In progress/In review) with optional deduplicated progress comments; Done only through finalize.

```bash
python3 -I dev/tests/test_v2.py           # baseline, QA cases, evidence, dashboard binding, upload, comment, lifecycle
```
