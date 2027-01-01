---
name: nextplay-dev-verify
description: "NextPlay Dev V3 - Independent TARGETED browser QA of the current local implementation through the existing website-qa agent, scoped by the impact analysis. Full website QA only when the user explicitly asks."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(curl -s *), Bash(git status*), Bash(git diff*), Bash(find * -newer *), mcp__github_nps_issues__issue_read, mcp__github_nps_issues__update_issue_status
---

# Independent QA handoff

Run id (optional): `$ARGUMENTS`

This reuses the existing QA system: `qa/config/qa-run.py` (extended only with `start-dev`), `qa/config/qa-guard.py`, the `website-qa` agent, checklist, templates and issue register. Do not edit any of them, never write `ACTIVE.json` or `CONFIRMATION.json` yourself, and never run `qa-run.py confirm`, `withdraw`, `close` or plain `start` (the user does that through `/qa` and the `nextplay-qa-*` commands, which keep working unchanged). Start no agent other than `website-qa` for QA. The developer agent cannot authorize its own QA.

## 1. Preconditions

`dev-run.py show <run>`: latest tests `passed`, latest review `clean`, status not `blocked`, QA attempts remaining. Record the code under test with `dev-run.py fingerprint`. Stop and say what is missing otherwise.

## 2. V3: targeted scope from the impact analysis

`dev-run.py impact <run>` computes the scope (changed files, pages, shared components, APIs, models, services, business processes, authorization, responsive layouts, regression areas) and the required checks `RC-n` / `REG-n`; high-risk changes (pricing/currency, checkout/payment, authentication/authorization, database) automatically include every directly affected business process and can never downgrade mandatory checks. Then `qa-authorize <run> --from-impact` (no question needed when `/nextplay-dev` started the run) and give `website-qa` the printed `qa_brief`. Full website QA is **never** part of a development run: use `/nextplay-qa-full` separately, or authorize it here only when the user explicitly asks for it (`qa-authorize --scope full --explicit-full "<the user's words>"`). Every `AC-n`, `RC-n` and `REG-n` needs its own result; a blocked or unexecuted mandatory check is never PASS.

## 2b. Manual scope selection (only when the user asks to choose)

From `modified_files` list affected routes (`routes/web.php`), checklist modules (`qa/checklists/master-checklist.md`), shared components (layouts, partials, JS/CSS, middleware, services) and business logic touched. Recommend one scope and explain why:

- `issue`: one page or flow, nothing shared touched;
- `module`: one module or one shared component (name it with `--modules`);
- `multi-module`: several modules (two or more names);
- `regression`: retest the register's open items plus the affected areas;
- `full`: layout, navigation, pricing, cart/checkout, auth or middleware;
- issue-then-full: run `dev-run.py qa-plan <run> --scopes issue,full`, then authorize each scope in turn.

Ask with AskUserQuestion. The answer is the authorization: record its words. Admin sign-in (`login`) is only ever offered for `full`, and the user signs in personally.

## 3. Prove the server serves this implementation

`curl -s -o /dev/null -w '%{http_code}' --max-time 15 http://127.0.0.1:8000/up` must be 200. Ask the user to confirm the server was started from this checkout after the changes and that assets are rebuilt (`npm run build`) or Vite runs; compare `public/build/manifest.json` with `find resources -newer public/build/manifest.json`. GET a changed page and find a marker of the change in the HTML (or a built asset). If you cannot show the running site reflects the change, do not start QA. Isolation of database, mail, payments and integrations is only ever the user's statement (standing confirmation); never read env files to check. Make no edits while QA runs.

## 4. Authorize and start

1. `dev-run.py qa-authorize <run> --scope <scope> [--modules A,B] [--approvals login] --description "<what to test>" --user-decision "<user's answer>"`. It binds the run, issue, scope and implementation fingerprint, expires in 4 hours and works once.
2. `python3 qa/config/qa-run.py start-dev <file printed above>`. It prints `QA RUN AUTHORIZED` with the QA run id, directories and approvals. If it prints `QA RUN NOT STARTED` (no or expired standing confirmation, server down, code changed, another run active), record `qa-attempt --result missing_authorization`, tell the user why, and ask them to run `/qa` to give the standing confirmation, then resume. Do not work around it.
3. Start exactly one `website-qa` subagent with: the QA run id, scope, modules, run and evidence directories, the development run id, issue number, original defect description, reproduction steps, expected behaviour, the acceptance criteria, before-implementation evidence (or the explicit statement that none could be captured), affected URLs and modules, regression scenarios and the fingerprint. State that the fix is applied, so it must independently verify each criterion and may reproduce the original defect only where the current code still allows it; the developer's claims are not evidence. If the agent or guard refuses (`QA GUARD`, `SAFETY BLOCK`), do not work around it.

### QA accuracy requirements for the brief (website-qa)

Add to the brief: for every acceptance criterion `AC-n` (and every relevant regression, `REG-n`) the agent writes an entry to `qa-reports/runs/<QA id>/cases.json`: `test_id`, `requirement`, `scenario`, `steps`, `expected`, `actual`, `status` (PASS, FAIL, BLOCKED or NOT APPLICABLE with a `reason`), `evidence` (file names). It uses real browser interactions and reliable locators, never artificial DOM changes; checks desktop, tablet and mobile where relevant, positive, negative and boundary cases, console errors, failed requests and server errors; repeats intermittent checks; measures animation, hover and scroll behaviour (timings, traces) because screenshots alone do not prove motion quality; claims no physical-device or cross-browser testing from viewport emulation; and separates pre-existing failures from regressions. It saves 3 to 6 screenshots of the actual tested states (after desktop, after mobile where relevant, the corrected interaction, a related regression) to `qa-reports/evidence/<QA id>/` and lists them in `screenshots.json` (`file`, `phase`, `viewport`, `test_id`, `url`, `captured_at`, `description`); no credentials or private data. Record the reason for the scope with `--scope-reason` if the default is not accurate.

## 5. Evaluate

Read the QA run's `report.md`, `report.json`, `inventory.json` and `finish-check.json`. Totals must add up, every criterion must map to a check, and failed, blocked, skipped and untested checks must be listed. Re-run `fingerprint`; if it differs from the authorization, the result is void. Then:

`dev-run.py qa-attempt <run> --result passed|failed|blocked --qa-run <QA id> --report qa-reports/runs/<QA id>/report.md [--failed <criteria...>]`

The script itself refuses `passed` unless every acceptance criterion has its own recorded PASS (or a justified NOT APPLICABLE) in `cases.json`, and unless the QA run consumed this run's authorization for the same fingerprint, all checks passed, nothing is blocked, skipped or untested, and tests and review are still current.

- **failed**: the attempt keeps the failed test ids and screenshots (all QA reports are retained; never edit them). Set the GitHub status back to In progress (via `/nextplay-dev`'s step 2.3 pattern, `--observed "In review"`), return the report to `nextplay-developer`, correct, retest, review, re-authorize, rerun. Three failed attempts block the run.
- **passed**: the issue stays In review. If `qa-plan` listed more scopes, authorize the next one. When status is `qa_passed`, run `/nextplay-dev-evidence` (build, verify, select, dashboard), then tell the user to run `/nextplay-dev-commit`. Do not commit or push.
