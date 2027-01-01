---
name: nextplay-dev-evidence
description: "NextPlay Dev - Baseline (before) evidence, the verified screenshot manifest, screenshot selection and the final approval dashboard for a run. Never changes code."
disable-model-invocation: true
argument-hint: "[run id] [baseline | build | select | dashboard | upload]"
allowed-tools: Agent, Read, Grep, Glob, AskUserQuestion, Bash(python3 dev/config/dev-run.py *), Bash(python3 qa/config/qa-run.py status), Bash(python3 qa/config/qa-run.py start-dev *), Bash(curl -s *), Bash(git status*), Bash(git diff*), Bash(git log*), Bash(git rev-parse*)
---

# Evidence

Request: `$ARGUMENTS` (default run: the one unfinished run). All commands are `python3 dev/config/dev-run.py <cmd> <run> ...`. Evidence only ever comes from the `website-qa` agent's own files (`cases.json`, `screenshots.json`, screenshots under `qa-reports/evidence/<QA run>/`) and from recorded test output. Never create, edit, crop, rename or fabricate a screenshot or a QA file; never write under `qa-reports/` or `dev-reports/` by hand.

## baseline (before any implementation)

1. Reproduce or document the current state (bug: reproduce; feature: the missing functionality; design: the existing UI against the reference file). Visual or browser issues need real "before" screenshots from `website-qa`, so run the read-only baseline: `qa-baseline-authorize <run> --user-decision "<the user's words>"` (only before any file is modified; needs the user's go-ahead and the standing QA isolation confirmation from `/qa`), then `python3 qa/config/qa-run.py start-dev <file>`, then one `website-qa` subagent. Brief it with: the QA run id, issue, affected URLs, reproduction steps, expected behaviour, that this is a **baseline of unchanged code**, consistent viewports (desktop 1440x900, tablet 768x1024, mobile 390x844), and that it must write `cases.json` (test_id `BASE-n`) and `screenshots.json` (phase `before`) as `website-qa.md` describes, capturing the actual affected state, never the homepage by default, and no private data.
2. `baseline-record <run> --qa-run <QA id>` (evidence, never a QA verdict).
3. `repro-record <run>` with a JSON object on stdin: `mode` (reproduced | not_reproduced | new_feature | new_design | backend_only), `urls`, `steps`, `expected`, `actual`, `browser`, `viewport`, `console_errors`, `network_errors`, `response_data`, `visual`, `responsive`, `baseline_qa_run`; for backend-only work `no_screenshot_reason`. If the issue could not be reproduced, say so (`mode: not_reproduced` plus `limitation`): no baseline is recorded as valid until you investigate further or the user answers; then `--accepted-by-user "<answer>"`. Never fabricate a baseline.

## build, verify, select (after QA passed)

`evidence-build <run>` snapshots the baseline and the passing QA run's screenshots into immutable copies and writes a numbered manifest (issue, QA run id, revision, tree fingerprint, file, test id, URL, viewport, capture time, description, SHA-256). It refuses unreadable images, hash changes, test ids no case recorded, secrets or local paths in text, and any missing mandatory shot (before; after on desktop; after on mobile for responsive work). `evidence-verify` re-checks everything. Look at each image with the Read tool before trusting it; if one shows credentials, tokens or customer data, stop and tell the user. V3: `evidence-autoselect <run>` chooses the standard set automatically (before desktop, after desktop, after mobile, before mobile, detail, regression; at most 6), so no question is needed under `/nextplay-dev`. Backend-only runs use test and API evidence with the recorded reason instead of screenshots. `evidence-select <run> --ids E01,E02,...` picks 1 to 6 for the dashboard and the GitHub comment (normally before, after desktop, after mobile, detail, regression).

## dashboard

`dashboard <run> --message "<proposed commit message>" --branch <target>` prints the approval dashboard (issue, root cause, implementation, files, tests, review, QA run, scope and reason, per-criterion counts, limitations, evidence directory, selected screenshots, branch, message) and its `dashboard_sha`. Show every selected screenshot with the Read tool so it renders in the app. Approval (`/nextplay-dev-commit`) must name that SHA; changing code, evidence, message or branch changes the SHA and cancels the approval.

## upload

`upload-bundle <run>` copies the selected screenshots to `dev-reports/runs/<run>/upload-bundle/`. The GitHub tools available here cannot upload files, so ask the user to drag those files into a GitHub comment box on the issue and to give you the generated `https://github.com/user-attachments/assets/<uuid>` URLs; `upload-record <run> --map E01=<url> ...` accepts only that URL form. If the upload fails: `upload-fail <run> --reason "..."` (status `EVIDENCE_UPLOAD_PENDING`, the issue stays open). `/nextplay-dev-finalize` continues from here.
