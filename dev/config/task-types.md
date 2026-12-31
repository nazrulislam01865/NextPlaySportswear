# Task-type workflows (NextPlay development agent)

One orchestrator (`/nextplay-dev`), one state controller (`dev/config/dev-run.py`), one QA agent (`website-qa`). The type is proposed by `dev-run.py classify` (labels, issue type, keywords), confirmed by you, and then drives the evidence gates in `dev/config/project.json` (`task_types`). `dev-run.py profile <run>` shows what is still missing; `implement-gate`, `set modified_files`, `qa-authorize` and `approve` refuse until it is recorded.

| Type | Skill | Needed before implementation | Before QA | Before approval | Plan approval |
|---|---|---|---|---|---|
| bug | `/nextplay-dev-bug` | reproduction | | | no |
| design | `/nextplay-dev-design` | design reference files, authorized sections, design-system analysis, reusable components | responsive check | reference comparison, screenshots | yes |
| ui_ux | `/nextplay-dev-design` | authorized sections, current behaviour, design-system analysis | responsive check | screenshots | yes |
| feature | `/nextplay-dev-feature` | architecture analysis, measurable acceptance criteria, validation/authorization plan | failure/edge-case tests, QA checklist extension | | yes |
| enhance | `/nextplay-dev-enhance` | current behaviour, backward compatibility | | | no |
| performance | `/nextplay-dev-optimize` | baseline measurement | comparable after measurement | | no |
| backend | `/nextplay-dev-feature` | architecture analysis, validation/authorization plan | failure/edge-case tests | | yes |
| api_integration | `/nextplay-dev-feature` | architecture analysis, sandbox confirmation, rollback plan | failure/edge-case tests | | yes |
| security | `/nextplay-dev-feature` | threat analysis | failure/edge-case tests | | yes |
| refactor | `/nextplay-dev-enhance` | behaviour baseline tests, architecture analysis | | | yes |
| database | `/nextplay-dev-feature` | architecture analysis, rollback plan, isolated-database confirmation | failure/edge-case tests | | yes |

Schema/migration files, dependency manifests and `config/services.php` always need your explicit `change-approval` (schema, dependency, integration) before they can appear in `modified_files`. Architecture and out-of-scope changes are recorded the same way. Migrations run only against isolated in-memory/test databases with test credentials and sandbox integrations; production migrations and production services are never touched.

## New design
Retrieve the reference files (they must exist locally; their SHA-256 is recorded; if missing, ask you, never invent). Analyse the design system (fonts, colours, spacing, theme files, Blade layouts, components, stylesheets); list reusable components; state exactly which sections are authorized; present the plan; implement only those sections, keeping routes, controllers, validation and business logic unchanged and reusing centralized typography, spacing and colours; check desktop, laptop, tablet and mobile; hand to `website-qa` with the visual/responsive scope; compare with the reference and capture screenshots.

## New feature
Functional requirements, measurable acceptance criteria, architecture inspection (tables, models, controllers, services, routes, APIs, frontend), dependencies and risks, plan, approvals for architectural/schema/dependency changes, implementation with validation and authorization, automated tests for success, failure and edge cases and data consistency, independent review, QA checklist extension (additions only), then module QA and regression QA by `website-qa`. No defect reproduction is required; existing business logic stays unless the approved feature changes it.

## Enhancement
Document current behaviour, requested changes and compatibility needs; implement inside the existing architecture; test old and new behaviour; targeted and regression QA.

## Performance
Record `measure --phase before` (metric, value, unit, direction, conditions), find the real bottleneck, optimize narrowly, `measure --phase after` under identical conditions. `profile` reports improved, unchanged, regressed or not comparable; only "improved" supports a claim. Functionality and visual design stay unchanged; performance QA plus regression QA.

## Everything else
Backend, API, security, refactor and database tasks follow the feature flow with their own evidence. Refactors must show behaviour-baseline tests that pass before and after.

The GitHub lifecycle (Todo, In progress, In review, Done) and every approval, commit, push and closure gate are identical for all types.
