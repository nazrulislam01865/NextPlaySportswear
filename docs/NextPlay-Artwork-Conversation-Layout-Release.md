# NextPlay — Artwork and customer approval layout follow-up

Baseline: the supplied `Archive 2(10).zip`, SHA-256 `3ff2b1a80829d831ed6e5f1bd49c0068c9a9bd94a5c320e6232183e8c455e089`.

## What changed

- Admin order detail groups customer-submitted originals and designer artwork versions within the artwork approval panel, with actual product names, dates, status, filename, and private View / Download. Older versions are presented together in product order, newest first, not in a separate previous-version accordion.
- Conversation is a sibling section with its own navigation target. Notes, customer feedback/reference files, and messages are attributed to the exact product and version. Existing authorized replies continue to submit to the same real endpoint; validation errors and success return to the Conversation section, scoped to the authoritative version. Historical thread display does not create new review actions.
- The upload, review, approval, forwarding and fulfillment processes remain the existing system. Current and historical versions are differentiated, including independent integration-owned review slots; a missing required artwork must not be presented as approved. No new workflow, fake datasets, or relaxed file access rules.
- The shared admin font, controls, and theme are retained. The existing sticky summary rail and single document scroll remain intact. The customer-facing review workflow was not redesigned.
- The reference mockup includes a View sent email button. The supplied application does not store a retrievable per-artwork sent-email receipt; the direct-invoice email outbox is unrelated. Rather than fabricate a sent record, the button is omitted. Existing notification delivery is unchanged.

## Installation

Use the full updated project as a code update, preserving your existing `.env`, database, uploaded/private artwork, storage, and secrets. There is no new migration in this follow-up; pending migrations from earlier releases still apply normally. Reconcile your own local changes before replacing files. After updating, clear/rebuild the normal Laravel caches and restart workers using your established deployment procedure. No production deployment or live email/payment was performed during QA.

## QA

- Locked PHP 8.4.27 dependencies installed; nine changed Blade templates compiled and linted. Production Vite build passed. The complete JS suite was run with identical dependencies and timezone: baseline 98/109, updated 98/109, exactly the same 11 existing failing identities; no new failures.
- Artwork feature route suite: 21/21, 280 assertions. Independent matched payment/approval/account-order suite: baseline 57/58, updated 62/63, 1,050 updated assertions, same one pre-existing failure related to the supplied settlement auto-publish behavior. Five new tests passed.
- Independent evidence-only settlement and historic saved-original rehearsals: 2/2, 56 assertions, including duplicate settlement, one version, eligible legacy reuse, cross-source denial, and production hold. No real provider calls.
- Actual authenticated browser: fourteen functional check groups on 1,440 / 390 / 320 px, including multiple products, historic/current versions, empty and support-view cases, private file actions, upload drawer, and real persisted reply; no uncaught errors. The final title alignment correction was independently recaptured, with zero horizontal overflow and zero title/file alignment delta at all widths. Synthetic screenshots and observations are under `docs/qa/artwork-conversation/`.
- The extracted application migrated a fresh isolated SQLite database, cached configuration/routes/views, and passed 28/28 affected artwork and private preview tests (350 assertions) on the final presentation. No new migration introduced.
- Full matched PHP regression: uploaded baseline 1,455/1,493 passing (20,310 assertions); revised 1,460/1,498 passing (20,392 assertions). Same 32 failing identities and 6 error identities in both, no removed tests, all five new tests passing. The full run preceded only the final presentational `<header>` → `<div>` alignment correction; the final markup passed the 28 extracted-route tests and separately repeated authenticated browser captures described above. Broad inherited failures are not a production sign-off.
