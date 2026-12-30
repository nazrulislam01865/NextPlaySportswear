# 06 — Implementation sequence and quality gates

## Phase 0 — Baseline and repository audit

- Confirm the active branch, clean/dirty working tree and existing local edits.
  Do not overwrite user work or revert unrelated files.
- Read root `AGENTS.md`, then all documents in this directory. `CLAUDE.md` is not required when using Codex.
- Inspect the actual code paths listed in `05-DATA-AND-EVENT-MAPPING.md`.
- Trace customer email events and payment state transitions before editing.
- Render the three current emails and record baseline behavior and existing
  tests. Do not use a production/staging database or real customer messages.
- Do not start implementation until the audit identifies the event ownership,
  real data sources and secure customer links.

**Gate 0:** all three email keys/views and current trigger paths are mapped;
all payment-success sources and duplicate guards are identified; no unverified
assumptions remain about private files or order fields.

## Phase 1 — Shared email presentation

- Reuse or carefully extend the existing branded email layout/components.
- Match the screenshots' canvas, message width, header, live logo, orange rule,
  navy typography, section heading, cards, CTA and footer.
- Keep layout table-based and styles inline for email client compatibility.
- Keep shared components presentation-only. Do not move payment/order business
  logic into Blade.
- Do not redesign unrelated customer or admin emails as a side effect. If a
  shared component changes, add regression tests for every affected template.

**Gate 1:** shared frame passes rendered HTML assertions and screenshot review;
current unrelated emails retain their existing appearance and content.

## Phase 2 — Order placed email

- Implement every section and the exact order specified in `02-ORDER-PLACED.md`.
- Populate each row from persisted order/item snapshots; support multiple lines.
- Preserve the current `order.customer-placed` key and published
  `order-confirmation` customization capability.
- Use only authorized customer file links and the order-detail CTA.

**Gate 2:** desktop and narrow screenshots are visually aligned; all dynamic
fields and edge cases pass tests; no payment-status misrepresentation.

## Phase 3 — Payment received email

- Add a distinct customer receipt view/key through the centralized mail system.
- Hook it into verified successful payment lifecycle(s) after commit only.
- Gate the “Paid in full” design on authoritative full settlement, including
  applicable installment/finance checks and zero outstanding balance.
- Guarantee once-only notification for provider retry/reconciliation/race.
- Prevent duplicate generic order-status and payment-received emails for the
  same transition unless existing product behavior requires both.

**Gate 3:** full settlement produces exactly one accurate receipt; pending,
partial, failed, duplicate and review-held states do not produce a false
full-payment receipt; existing financial behavior is unchanged.

## Phase 4 — Artwork approval email

- Rebuild the existing `artwork.customer-proof-ready` layout to the screenshot.
- Keep proof version/file identity tied to the matching order item.
- Keep artwork and download access behind existing customer authorization.

**Gate 4:** current proof and correct item are shown; secure links work; no
private path, admin URL, or unauthorized file is exposed.

## Phase 5 — Regression, client rendering, and completion

- Run targeted mail feature tests and relevant order/payment/artwork tests.
- Render each email with synthetic fixtures covering realistic values and edge
  cases. Never use real customer PII or real payment identifiers in screenshots.
- Capture final desktop and mobile screenshots and compare them side-by-side
  with the four references. Verify section order and content before tuning
  small spacing differences.
- Test Gmail web/mobile, Apple Mail, and Outlook rendering where available.
- Verify text-only fallback if current delivery stack supports it; do not
  remove existing text alternatives.
- Run PHP lint and Pint only on changed PHP files; use the safe test invocation
  in root `AGENTS.md` (and verify executable paths before use).
- Report exact test commands and results, files changed, any visual deviations,
  and data not available in the current schema.

**Gate 5:** all three screenshot comparisons pass; existing mail, payment,
order and artwork approval regressions pass; no unrelated files or generated
artifacts are present in the diff.

## Non-negotiable no-go items

- Do not make financial state changes to get the screenshot badge to appear.
- Do not trigger a receipt from a client-side redirect or unverified callback.
- Do not expose private artwork files through a public asset path.
- Do not hardcode example customer or order values.
- Do not change the visual prototype/screenshots.
- Do not run destructive database commands, change local database config, read
  `.env` files, or execute migrations against any persistent database.
- Do not claim exact visual parity without generated screenshots and a direct
  comparison with all supplied references.

## Required final report from Codex

1. The email event/view mapping for all three customer templates.
2. A concise list of changed files and why each changed.
3. Which real source fields populate each visible section.
4. How full payment and once-only receipt delivery are guaranteed.
5. Confirmation that private artwork links remain customer-authorized.
6. Test commands/results and generated screenshot paths.
7. Any unmet acceptance item or field not available from the current data model.
