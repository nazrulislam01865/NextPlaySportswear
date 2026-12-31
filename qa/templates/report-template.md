# QA report: {{run ID}}

**Result:** {{one or two sentences: overall state and the most important finding}}

| | |
|---|---|
| Mode | {{mode and argument}} |
| Started / finished | {{timestamps}} |
| Site | {{base URL}} |
| Git commit | {{from the main conversation, or "not recorded"}} |
| Roles tested | {{guest, customer, admin role}} |
| Viewports | {{list}} |
| Approvals given | {{categories, or "none: read-only"}} |
| Completion | {{complete, or partial and why}} |

## Environment

The user confirmed isolation for this run; it was not independently verified.

| Check | Status |
|---|---|
| Local, non-production database | {{confirmed by user}} |
| Mail and SMS isolated | {{confirmed by user}} |
| Payments disabled or in test mode | {{confirmed by user}} |
| Integrations isolated | {{confirmed by user}} |
| Production image requests | {{accepted or blocked}} |

## Totals

| Module | Planned | Passed | Failed | Blocked | Skipped | Untested |
|---|---|---|---|---|---|---|
| {{module}} | | | | | | |
| **Total** | | | | | | |

## Confirmed issues

| ID | Severity | Confidence | Module | Title | New or known |
|---|---|---|---|---|---|

Details are in `qa-reports/issues/<ID>.md`.

## Suspected issues

Not reproduced reliably, so not in the register.

| Observation | Where | What would confirm it |
|---|---|---|

## Regression results

{{Regression runs only: ID, previous status, result, new status}}

## Console and network summary

| Page | Console errors | Failed requests | Notes |
|---|---|---|---|

## Blocked, skipped and untested

Every check that did not run, with the reason.

| Check | Status | Reason | What it needs |
|---|---|---|---|

## Data effects

| Effect | Count or detail | Cause |
|---|---|---|
| `POST /products/visitor-activity` | {{count}} | Automatic page-load request |
| Product pages opened (visit recorded) | {{count}} | Automatic page-load request |
| Records created or changed | {{list, or none}} | {{approved action}} |
| Requests to the production image host | {{count}} | Catalogue images |

## Questions and next steps

{{Decisions needed from the user, most important first}}

<!--
report.json holds the same facts:
{
  "schema_version": 1,
  "run_id": "", "mode": "", "argument": "", "started_at": "", "finished_at": "",
  "completion": "complete | partial", "completion_reason": "",
  "base_url": "", "environment": {}, "approvals": [], "roles": [], "viewports": [],
  "totals": {"planned": 0, "passed": 0, "failed": 0, "blocked": 0, "skipped": 0, "untested": 0},
  "modules": [{"code": "", "planned": 0, "passed": 0, "failed": 0, "blocked": 0, "skipped": 0, "untested": 0}],
  "confirmed_issues": ["NPQA-0001"],
  "suspected_issues": [{"observation": "", "url": "", "would_confirm": ""}],
  "not_run": [{"check": "", "status": "", "reason": "", "needs": ""}],
  "data_effects": {"visitor_activity_posts": 0, "product_pages_opened": 0, "records_changed": [], "production_asset_requests": 0},
  "questions": []
}
planned = passed + failed + blocked + skipped + untested, overall and for each module.
-->
