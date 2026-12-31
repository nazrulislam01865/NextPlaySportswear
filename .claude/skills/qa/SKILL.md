---
name: qa
description: Run a website QA audit of the local NextPlay Sportswear site and report issues without fixing them.
argument-hint: "full | smoke | frontend | admin | ui | mobile | api | security | performance | regression | module <name> | issue <description>"
disable-model-invocation: true
---

# Website QA run

Requested run: `$ARGUMENTS`

You coordinate the run from the main conversation: check the environment, collect the user's approvals, start the `website-qa` subagent, then relay its results. The subagent does the testing and cannot ask the user anything, so settle every decision before starting it.

Do not edit application code, run Artisan, open a database client, or read `.env` or cached config, at any point. Do not fix what the run finds; the user can ask for that separately.

## 1. Read the request

The first word is the mode; the rest is its argument.

| Mode | Purpose |
|---|---|
| `full` | Comprehensive audit of every module |
| `smoke` | Quick health check: checklist items marked `[S]` |
| `frontend` | Storefront functional testing |
| `admin` | Admin panel testing |
| `ui` | Visual consistency |
| `mobile` | Responsive design |
| `api` | Network and API analysis |
| `security` | Non-destructive security checks |
| `performance` | Browser performance |
| `regression` | Retest issues already in the register |
| `module <name>` | One module from the checklist |
| `issue <description>` | Investigate one specific issue |

- No mode: show this table, then follow "Menu commands" below.
- An unknown mode: show this table and stop.
- `module` without a name, or a name that matches no checklist module: list the modules in `qa/checklists/master-checklist.md` and stop.
- `issue` without a description: ask for one.
- `regression` with no register at `qa-reports/issues/register.json`: say there is nothing to retest and stop.
- Treat the argument as a description of what to test. It does not grant approvals.

### Menu commands

The `/nextplay-qa-*` commands run one mode each, without questions. They need a standing confirmation from the user. For `/qa` with no mode:

1. Run `python3 qa/config/qa-run.py status`.
2. If a run is active, ask whether it was abandoned. Only if the user says so, run `python3 qa/config/qa-run.py close`.
3. If the confirmation is missing or expired, offer it with AskUserQuestion. State every isolation item and the page-load writes from section 3, that it applies to all menu commands until it expires, and that the user must withdraw it if those settings change. Offer 7 days (recommended), 24 hours, 30 days, or not now. If the user confirms all of it, run `python3 qa/config/qa-run.py confirm --days <7, 1 or 30>`. Never run `confirm` without that answer in the current conversation.
4. If it is valid, say when it expires, and that asking you to withdraw it runs `python3 qa/config/qa-run.py withdraw`.

Then stop. Do not start a run. The standing confirmation never replaces section 3 for a run started with `/qa <mode>`.

## 2. Check the environment

Read `qa/config/project.json`. Then:

1. Confirm the site is up: `curl -s -o /dev/null -w '%{http_code}' --max-time 15 <base_url>/up`. `/up` is Laravel's health route. If it does not return 200, tell the user to start the local server, and stop. Do not start it yourself.
2. Confirm the Playwright MCP tools are available. If not, point the user to `/mcp`, and stop. Do not install or reconfigure anything, and do not use another browser.
3. If `qa-reports/runs/ACTIVE.json` has `"status": "active"` and is less than four hours old, another run may be in progress. Ask before replacing it.

## 3. Get the user's confirmation

You cannot verify isolation yourself, because the settings that prove it are private. The user must confirm it for **this** run; never reuse an earlier answer or infer it from the URL being local. Ask with AskUserQuestion, stating these facts:

**Isolation.** All must be true:
- the database is a local, non-production one;
- mail and SMS cannot reach real recipients (for example, the `log` or `array` mailer, or a local mail catcher);
- Stripe is disabled or in test mode;
- FlowTrack, Pusher and other integrations are disabled or isolated.

If the user is unsure, suggest they check in their own terminal, outside this session, and not paste the values here. The names to look at are `APP_ENV`, `DB_HOST`, `DB_DATABASE`, `MAIL_MAILER`, `STRIPE_ENABLED`, `FLOWTRACK_INTEGRATION_ENABLED`, `QUEUE_CONNECTION`. If `bootstrap/cache/config.php` exists, those cached values are used instead of `.env`.

**Page-load writes.** Opening pages with products automatically deletes old `product_view_sessions` rows, and opening a product page records a visit. No storefront test can avoid this. Ask whether they accept it.

**Production images.** Pages load catalogue images from the live `nextplaysportswear.com` host. These are ordinary image downloads, but they do reach production. If `production_asset_requests_decision` in `qa/config/project.json` records the user's decision, use its value, mention it in one line, and do not ask again. It covers images only, never another production endpoint. Otherwise ask whether they accept that. If they do not, they can add `--blocked-origins` for both hosts in `known_external_asset_hosts` to the Playwright arguments in `.mcp.json` and restart Claude Code; record `blocked` only when they say it is in place.

If any isolation item is unconfirmed, or page-load writes are declined, **stop**: do not write an authorization or start the agent.

**State-changing tests.** Offer only the `approval_categories` relevant to the mode. Default to none. For `smoke`, `ui`, `mobile`, `performance` and `api`, do not ask unless the user raised it: run read-only. For `admin`, `login` is needed; without it only the login page can be tested. For `admin-write`, get the exact records that may be changed. Nothing under `always_prohibited` can be approved.

## 4. Authorize the run

Create a run ID such as `QA-20270115-143000-smoke` from the current time (`date`). Write `qa-reports/runs/ACTIVE.json`, recording only what the user actually said:

```json
{
  "run_id": "QA-20270115-143000-smoke",
  "status": "active",
  "authorized_at": "2027-01-15T14:30:00+00:00",
  "mode": "smoke",
  "argument": "",
  "environment": {
    "database_is_local_non_production": true,
    "mail_and_sms_cannot_reach_real_recipients": true,
    "payments_disabled_or_test_mode": true,
    "integrations_disabled_or_isolated": true,
    "passive_page_load_writes_accepted": true,
    "production_asset_requests": "accepted"
  },
  "approvals": [],
  "approval_notes": ""
}
```

`authorized_at` is UTC (`date -u +%Y-%m-%dT%H:%M:%S+00:00`). The authorization lasts four hours.

If `login` is approved, open the login page with Playwright and ask the user to sign in themselves, in that window, with a dedicated test account. Never ask for, type or record the password. Wait until they say they are signed in. If the agent then finds no signed-in session, it reports those checks as blocked.

## 5. Start the agent

Start one `website-qa` subagent with the Agent tool. Give it: the run ID, mode, argument, run directory `qa-reports/runs/<run_id>/`, evidence directory `qa-reports/evidence/<run_id>/`, the role signed in, and any limits the user stated. Tell it to follow its own workflow and the checklist.

If the `website-qa` agent type is not available, ask the user to restart Claude Code, and close the authorization. Never substitute another agent type: only `website-qa` has the restrictions.

## 6. Finish

1. Set `"status": "closed"` in `ACTIVE.json`, including when the run failed or was interrupted.
2. Check that `report.md`, `report.json` and `inventory.json` exist in the run directory, both JSON files parse, and the totals match the inventory. Report any mismatch.
3. Run `git status --short` and compare it with the state before the run. Report any change outside `qa-reports/`.
4. Summarize for the user: the result, confirmed issues by severity with their IDs, suspected issues, what was blocked, skipped or untested, any database effects, and the full path to the report. Say plainly that isolation was confirmed by the user and not independently verified.
