# 07 — Codex execution prompt

Run this from the NextPlay project root after placing the updated `AGENTS.md` and
`docs/customer-transactional-email-redesign/` in the NextPlay repository root.
Codex reads `AGENTS.md`; it does not need `CLAUDE.md`.

---

You are implementing the customer transactional email redesign for NextPlay
Sportswear. Treat the supplied screenshots in
`docs/customer-transactional-email-redesign/reference-images/` as immutable,
non-negotiable visual acceptance references. The design must match the supplied
prototype screenshots exactly in content hierarchy, section order, structure,
card geometry, spacing, borders, color, logo treatment, CTA, typography, and
responsive behavior. Do not redesign the prototype or alter the reference PNGs.

Read `AGENTS.md` and every Markdown file in
`docs/customer-transactional-email-redesign/` before changing code. The three
per-email specs are authoritative. The local `prototype-reference.html` is a
screenshot gallery; the original interactive prototype URL was not included in
the archive, so do not invent one.

Scope is limited to customer-facing email bodies for:

1. Order placed / order received.
2. Payment received (only a verified, fully settled payment for the full-payment
   design shown).
3. Artwork ready for customer approval.

Do not change admin emails, unrelated customer emails, the storefront, the
prototype, the payment provider integration, financial rules, order permissions,
or artwork approval policy except where a narrowly scoped integration is
required to dispatch the new receipt notification correctly.

### Required execution method

**Step 1 — Audit first; no code changes yet.** Inspect the working tree and
preserve all existing user edits. Verify the actual current code for all event
paths described in `05-DATA-AND-EVENT-MAPPING.md`. Inspect `Order`, `OrderItem`,
`OrderPayment`, `ArtworkProof`, their snapshots/helpers, secure customer routes,
product/file thumbnail handling, the current email customization system, and
mail tests. Trace every payment path including standard provider success,
direct invoices, installments, after-commit callbacks, retries and
reconciliation. Identify existing idempotency guarantees. Report the audit
findings and implementation plan in the task notes before coding.

**Step 2 — Implement the shared frame and order-placed email.** Preserve the
current `order.customer-placed` event key and admin email customization
behavior, while making the visible email structure match both order-placed
screenshots. Render every real order line and the exact sections in
`02-ORDER-PLACED.md`. Do not hardcode the screenshot's sample values.

**Step 3 — Implement a distinct payment-received customer email.** The inspected
baseline has no separate payment-received customer view; payment success
currently routes through the generic order status notification. Add a distinct
key/view using the existing centralized mail pipeline. Trigger it only after
a verified persisted payment and transaction commit, only when authoritative
financial state says the order is fully settled, and only once per business
receipt event. Partial payments, deposits, pending sessions, failed attempts,
unverified returns, duplicates, additional captures requiring review, and
finance/installment holds must never be called “Paid in full”. Preserve their
existing correct behavior. Do not send both a generic order-status message and
this receipt for the same transition unless the existing product contract
requires both and tests prove it.

**Step 4 — Rebuild the artwork-approval email.** Preserve the existing
`artwork.customer-proof-ready` event and secure customer workflow. Match
`04-ARTWORK-APPROVAL.md`. Use the correct proof version, correct associated
order item, actual file name and upload time, and customer-authorized routes.
Do not expose private file paths or use admin routes.

**Step 5 — Test and compare visually.** Add/update tests for all dynamic fields,
multiple lines, absent optional data, long names, all relevant payment states,
repeated payment events, multiple payment pathways, proof version matching,
private file-link security and preservation of unrelated email mappings. Render
synthetic desktop/mobile email previews and compare all three designs with the
provided screenshots. Do not claim visual parity without those comparisons.

### Technical constraints

- Keep using Laravel Blade and the existing centralized transactional mail
  pipeline. No new frontend framework or third-party mail rendering
  dependency.
- Use table-based email structure and inline styles. Do not rely on Vite CSS,
  scripts, flex/grid, or external fonts.
- Use the active branded logo and existing email tokens where appropriate.
- Use persisted snapshots and existing money/financial-state services; never
  recompute or invent price, tax, shipping, discount, or paid amounts in Blade.
- Use only safe customer-facing routes and authorized artwork downloads.
- Escape all data. Do not leak `.env`, credentials, provider payloads, private
  storage paths, admin URLs, or customer data into logs/screenshots/docs.
- Preserve existing published order-confirmation customizations within the
  approved layout slots.
- Follow database safety rules. Never run destructive commands, never access
  `.env`, never use a persistent database for tests, and never execute a
  migration against a persistent database.
- Follow the PHP 8.3+ and cache-bypass test-safety instructions in root
  `AGENTS.md`. Verify the PHP executable before use; do not assume an archived
  absolute path exists.

### Done means

All exact section and content requirements in the three email specifications
are implemented; all four screenshot references are accounted for; desktop and
mobile email screenshots have been compared; targeted and regression tests pass;
financial/payment behavior remains unchanged; no private file is made public;
and the final report lists exact files, tests, visual evidence, and any
limitations. Do not stop after only writing a plan unless a verified blocker
prevents safe implementation. If a blocker exists, finish all safe work and
identify the blocker precisely.
