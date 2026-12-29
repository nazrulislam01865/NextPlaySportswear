# NextPlay combined release: category loading and invoice postcode

This single full project includes the exact verified category-image loading and database-loading improvements, plus the delivery postcode remote-area indicator for Sales Management invoices.

## Invoice behavior
- Delivery country and postcode are explicit structured fields; optional city/state supports the shared remote-area matcher. No lookup until a country and meaningful postcode exist. 350ms debounce, cancel/ignore earlier responses, retry if lookup fails. Lookup permission requires the existing invoice-management scope and returns only the boolean classification; responses private/no-store.
- Selected existing customers auto-fill their actual structured delivery address when available. Remote-area classification is independent of the manually entered negotiated remote/private area fee; the system never silently adds or converts a surcharge.
- Draft save and issue recheck the actual server-side rules, then freeze verified classification and structured postcode fields when the invoice is issued. A later successfully verified payment creates/updates the existing central order using that snapshot. Unclassified historical invoices retain nullable classification and historical fee compatibility.
- The existing invoice currency, amount, payment gateway, idempotency, HTTPS and verification workflow is retained. No live email or payment was submitted in QA.

## Verified evidence
- Exact combined Vite production build; manifest six entrypoints/seven asset references verified. Fresh extraction route cache, Blade view cache and all 166 migrations passed.
- One new nullable additive migration `2026_12_29_170000_add_direct_invoice_delivery_postcode.php`. Synthetic prior invoice/order/payment records remained byte-equivalent; pre-created postal column recovered and migration replay twice, historical remote classification remains NULL. Back up the database, migrate and clear compiled views on local/staging deployment. Native MySQL/MariaDB was not exercised in this synthetic SQLite rehearsal.
- Exact combined real-browser invoice workflow 8 scenario groups, 10 actual endpoint lookups, zero JS errors, independently persisted GB AB37 9AA remote tag and manually entered 235 minor-unit fee; saved and reopened real draft, preview, no order/email record, desktop and 390px mobile without overflow.
- Exact category rerun 13 scenario groups; identical image/clickable-layout geometry and height versus supplied baseline in all 9 route/viewport comparisons, same initial and total requests, native lazy far image, one fallback, terminal failure, already-loaded image, JavaScript-disabled behavior.
- Focused combined Laravel: 89/90, 1331 assertions, one inherited historical artwork test (same failure in exact uploaded baseline).
- Full PHP against original uploaded Archive 3(7): {'passed': 1511, 'failure': 39, 'error': 5} → {'passed': 1517, 'failure': 39, 'error': 5}; 6 newly passing cases, no new failure/error identities. Compared against category-only archive separately: {'passed': 1513, 'failure': 39, 'error': 5} → {'passed': 1517, 'failure': 39, 'error': 5}, no new failure identities. Inherited failures remain, not a claim of zero pre-existing defects.
- Full JS against exact uploaded baseline: {'passed': 100, 'failure': 16} → {'passed': 102, 'failure': 16}; same inherited identities, two added passing tests.
