# NextPlay — Agent Instructions

These rules apply to all coding agents working on this repository, including Claude Code, Codex, and other automated agents.

## 1. Project conventions

- Backend: Laravel 13, PHP 8.3+, Eloquent, Form Requests, policies, Blade components, named routes.
- Frontend: Blade + Alpine.js + Tailwind utilities + project-authored CSS; Vite builds the storefront bundle.
- Preserve the project's existing service/controller/request/component boundaries. Keep business logic out of Blade templates.
- Prefer extending an existing component or service over introducing a parallel implementation.
- Follow nearby file conventions, formatting, accessibility patterns, route naming, and test style.
- No new framework, dependency, CSS utility library, icon library, or build system for these five UI fixes.

## 2. Hard safety and scope boundaries

- Do not modify customer order totals, products, pricing, discounts, fulfilment, shipment, payment, refunds, referral reward calculations, or FlowTrack synchronization.
- Do not change account authentication middleware, verification requirements, session versioning, ownership policies, role permissions, password hashing, or password validation.
- Do not expose customer artwork, personalization files, proofs, or reference attachments through `public/`, public symlinks, guessed storage URLs, or unauthenticated endpoints.
- Do not trust filenames, extensions, client-provided MIME values, hidden form fields, or browser-supplied order/item IDs for access decisions.
- Do not render user-uploaded SVG/HTML as active inline browser content. Only preview formats explicitly allow-listed and validated from the stored file's actual content type.
- Do not make account select changes global if a narrowly scoped Artwork Approvals rule will fix the issue.
- Do not change global typography tokens or product/catalog CSS to fix an account-only heading/card/dropdown issue.
- Do not change unrelated customer-facing pages, admin pages, checkout, product cards, catalog filters, header/footer, or the shared account sidebar unless a direct dependency is demonstrated.
- Do not remove existing fields, options, statuses, actions, empty states, pagination, validation messages, or download links.
- Do not add database migrations or alter stored account/order data for presentation-only work.
- Never run `migrate:fresh`, `db:wipe`, destructive seeders, bulk file cleanup, or production database writes.
- Never read, print, copy, or commit `.env` secrets, API keys, credentials, private customer files, or real customer data.

## 3. Styling and asset rules

- Keep account-specific styling scoped under the existing storefront/account containers or a new narrowly scoped account class.
- Reuse tokens from `resources/css/storefront-theme.css` and `resources/css/storefront-typography.css`; do not hardcode a new brand palette or font family.
- The five-card Bulk Quotes group is the visual reference for metric cards. Reproduce its geometry and hierarchy, not its page-specific colors as a universal requirement.
- Keep semantic tone differences (pending/warning, confirmed/success, closed/neutral) while using one shared card structure.
- Keep `resources/css/storefront.css` as the Vite source. `resources/css/storefront-typography.css` is the authored typography source for the separately published `public/css/storefront-typography.css`; regenerate the published file with `python3 deploy/build-storefront-typography.py` when the authored typography source changes. Never hand-edit the generated file.
- `public/css/nextplay-select-ui.css` and `public/js/bulk-quote-selects.js` are directly served account-select assets. Inspect their behavior before editing; avoid changing shared select behavior for unrelated forms.
- Update cache-busting versions only when a directly served static asset actually changes and the existing project convention requires it. Do not change cache IDs speculatively.

## 4. Accessibility requirements

- All new controls must be keyboard operable and have a meaningful accessible name.
- Password reveal controls must be `type="button"`, update `aria-label`, `aria-pressed`, and `aria-controls`, and must not submit the form.
- Password fields must be masked by default and blank after a failed validation response; never repopulate or expose password values.
- Dropdown text must remain readable, with a visible focus state. Preserve the native select's name/value/change/form semantics and the existing custom dropdown's keyboard/listbox behavior.
- Metric cards that navigate must remain real anchors with meaningful destinations; non-navigation metrics must not be presented as fake links or buttons.
- Artwork previews need meaningful alt text; download controls need clear labels and keyboard focus.
- Preserve visible focus indicators, contrast, and minimum usable hit areas.

## 5. Issue-specific implementation guardrails

### Artwork attachments in order details

- Work from `resources/views/components/shared/order-artwork-details.blade.php`, the customer account item-row, and `OrderCenterController::configurationFile()`.
- Preserve the existing authenticated account route and `OrderPolicy::view` ownership check.
- Keep the current download response as the download path. Prefer a separate explicit preview endpoint or a tightly constrained preview mode; do not silently change the default download response.
- Validate file ownership, order-item/order relationship, allowed storage prefix, path traversal, file existence, and actual stored MIME type on every request.
- Use private storage and `private, no-store` response headers. Never reveal raw storage paths.
- Offer a download for every file, including unsupported/unknown formats and preview failures. An unavailable preview must not leave a broken image as the only UI.
- Allow-list only safe browser-preview types. Raster PNG/JPEG/WebP may be previewed after actual MIME verification. PDF may be previewed only if the response is explicitly `application/pdf` and the browser preview path is handled safely. Do not inline SVG, HTML, or unknown types.

### Password visibility

- The reusable `resources/views/components/storefront/auth/password-input.blade.php` already implements an Alpine-based visibility toggle. Prefer reuse/extension over a new JavaScript implementation.
- Keep the existing account password route, `UpdatePasswordRequest`, `ProfileController::updatePassword()`, current-password verification, password hashing, notification, and session regeneration unchanged.
- If the reusable component needs a helper-text or error-state enhancement, preserve its existing auth-page behavior.

### Shared My Account metric cards

- Create one reusable account metric/counter card component with props for icon, value, label, caption, tone, and optional destination.
- Use it on Dashboard, Orders, Addresses, Payment Methods, Artwork Approvals, and Bulk Quotes so Bulk Quotes is also rendered by the shared component.
- Preserve the current values and route destinations. Do not change controller/service queries or calculate counts in Blade.
- Maintain the current number of columns/layout intent for each group, then apply a consistent responsive collapse strategy.

### Artwork status dropdown

- The account page already loads `bulk-quote-selects.js`, which enhances native selects inside `[data-account-controls]`.
- Scope width/no-wrap changes to the Artwork Approvals status filter. Do not break other account filters or the bulk quote request form.
- Keep the trigger, selected label, and menu dimensions stable for All Statuses, Pending Review, Approved, Needs Revision, and Rejected.

### Referral headings

- Change only the Refer a Friend page heading/section heading copy and any directly related heading presentation required by the screenshot.
- Keep uppercase CTA labels such as Copy Link, Share by Email, and Share Link unless a screenshot or acceptance criterion specifically requires changing them.
- Do not globally change Rewards page, navigation, button, eyebrow, or status-pill casing.
- Update regression assertions that currently require the incorrect uppercase referral title.

## 6. Test and delivery rules

- Add feature coverage for private artwork preview/download and owner/foreign-user behavior.
- Add regression coverage for password reveal controls and each relevant account metric group.
- Update referral markup regression assertions to the intended case.
- Add a source-level check for fixed one-line artwork status labels if browser automation is unavailable, but do not treat it as visual proof.
- Run PHP formatting/syntax checks for changed PHP files, relevant existing regression scripts, relevant PHPUnit feature tests, and `npm run build`.
- Test the account pages at desktop, tablet, and narrow mobile widths with an authenticated customer account.
- Report failed, skipped, unavailable, and passed checks separately. Never state that visual QA passed without opening the rendered pages.

## 7. Database and secret-file protections (non-negotiable)

- Treat all databases as persistent user data. Never assume a database is disposable because the task is a UI change or the repository is a development checkout.
- Do not run `php artisan migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `db:seed`, `schema:drop`, or equivalent commands unless the user separately gives an explicit, current instruction for a specific isolated disposable database. The project guard intentionally blocks several of these operations.
- Do not execute raw SQL or application code that drops tables/schemas/databases, truncates tables, deletes all rows, or clears production/business data.
- Do not access production databases, production-like customer data, live payment data, or remote database hosts. Use a disposable local test database or a sanitised clone with restricted privileges.
- Never read, print, edit, copy, upload, or commit `.env`, `.env.*`, credentials, secrets, certificates, private keys, or database dumps. Never place secret values in logs, test output, screenshots, issue comments, or generated documentation.
- Do not disable the `.claude/settings.json` permissions or `.claude/hooks/protect_database_and_env.py` guard. Do not bypass them with wrapper commands, scripts, alternate shells, direct database clients, or other tools.
- Before any operation that may alter persistent data or schema, require a verified backup and explicit user authorization for the exact target. If this cannot be established, stop and ask the user to perform the operation manually.
- Do not weaken filesystem permissions or flags on protected files. `chmod 600` on `.env` is a useful protection against other local users, but it does not stop a process running as the same macOS user; Claude Code deny rules and OS/database isolation are also required.
