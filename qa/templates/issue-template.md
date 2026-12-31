# {{ID}}: {{Title}}

| Field | Value |
|---|---|
| Issue ID | {{NPQA-0000}} |
| Module | {{checklist module code and name}} |
| URL | {{local URL, with tokens redacted}} |
| Severity | {{critical, high, medium or low}}: {{why}} |
| Confidence | {{high or medium}}: {{times reproduced}} |
| Status | {{open}} |
| Role and viewport | {{guest, customer or admin role}}, {{width x height}} |
| Market | {{currency selected}} |
| First seen / last seen | {{run ID}} / {{run ID}} |

## Reproduction steps

Starting state: {{fresh browser, role, market, cart contents}}

1. {{step}}

## Expected behaviour

{{What should happen, and the basis for it: source, visible copy or an existing test}}

## Actual behaviour

{{What happens}}

## Screenshot evidence

- `{{qa-reports/evidence/<run_id>/<file>.png}}`: {{what it shows}}

## Console or network evidence

{{Exact message, or method, path and status. "None observed" if none. No cookies, tokens or personal data.}}

## Relevant source files

- `{{path:line}}`: {{why it matters}}

## Probable root cause

**Observed:** {{facts}}

**Inferred:** {{reasoning, and what would confirm it}}

## Recommended solution

{{Advice for the developer. Not applied.}}

## Regression test requirements

- Browser: {{steps and the result that proves it is fixed}}
- Automated: {{existing test file to extend, or new test needed, with the assertion}}
- Also recheck: {{related areas the fix could affect}}

## History

| Date | Run | Change |
|---|---|---|
| {{YYYY-MM-DD}} | {{run ID}} | Reported |
