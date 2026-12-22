# NextPlay security review and release QA

For the next release built on this baseline, see the [deeper security QA report](NEXTPLAY_SECURITY_DEEPER_QA.md).

## Scope and decision

Security-only candidate based on **Archive 2(5).zip**, SHA-256
`43632e1d263c3c48f6122cd3f196b91de80a945316ac874f0740a3c01527e405`.
This package does not overlay the separately delivered five-fix ZIP. Changes
already present in the uploaded source remain its baseline. The review covered
application source, registered routes and policies, locked dependencies, and
release assets. It was not a production audit, external assessment, or a
guarantee against breaches. No live customer data, provider calls, payments,
deployments, or live configuration were used.

## Implemented controls

| Area | Change | How to verify |
|---|---|---|
| Private pages and files | Account, admin, cart/checkout, tracking, payment returns and other sensitive routes have explicit private/no-store caching and a no-referrer policy. Original artwork, proofs and quote attachments verify stored media type before inline rendering, never trust the supplied type alone, and keep existing ownership and private storage boundaries. Non-viewable files stay downloadable by authorized users. | Private response, artwork, order and quotation feature checks. |
| Account recovery and admin | Rejected password resets return consistent public feedback without changing valid resets. Holiday Calendars now apply existing shipping grants; direct calling-code creation needs the country master-data write permission. Existing Quotation Payment Terms controller checks are also applied centrally. | Recovery, admin permission mapping and appropriate authorized workflow tests. |
| Checkout and payments | Replays and payment returns are bound to the authenticated customer and their own order. Coupon capacity and redemption are checked in the order transaction, with existing prices, discounts and payment-provider checks preserved. | Checkout amount, Stripe simulation, refund, reconciliation and approved installment tests. |
| Opt-in privacy | Public newsletter submissions preserve an existing opt-out and original consent history without exposing subscription status. No new resubscription policy was added. | New, repeated-active and opted-out subscription fixtures. |
| Server-to-server integration | Keep authorization and throttling; require HTTPS for production outbound branding and disable redirects where hardened. Store only allow-listed diagnostic context, not raw remote response content. | Local synthetic integration contracts, authorization and diagnostic tests. |
| Supply chain | Updated the lockfiles and rebuilt assets. The candidate passed the platform requirements check on PHP 8.4.28. Composer and npm audits reported zero known advisories on the updated locks at the time checked, not a guarantee against undisclosed issues. | Run fresh lockfile audits and build in the same PHP/Node versions used for release. |
| Release boundary | Excluded logs, nested archives, generated caches, uploaded/storage data, macOS metadata and root QA/mockup HTML. Added ignore rules and a source-ZIP preflight. The Nginx example now keeps unapproved files below the public-storage route out of generic static matching. | Source ZIP and Nginx source checks; validate actual server configuration separately. |

The registered route inventory contains 524 routes. The review sampled module
ownership and permission enforcement; the count is not a claim that each
route was tested in a browser. Catalog, product/category media, pricing and
promotions, shipping and support/admin routes had their relevant filters,
access policies and operational boundaries reviewed; business policy and
presentation outside the security findings were not redesigned.

## Remaining checks before a real deployment

1. **Web server and CDN.** Use Laravel's `public/` as the document root;
   do not map private disks into it. Check the merged Nginx/Apache config and
   effective TLS, secure/HttpOnly/SameSite cookie attributes, production debug
   settings, and the CDN no-cache rules on signed-in pages. The included Nginx
   sample is not installed automatically. Review the effect of the existing
   inline/eval CSP allowances separately; changing them requires browser
   coverage for Alpine and checkout. Browser history is not disabled.
2. **Third parties.** On a private staging copy with synthetic accounts, run
   one provider-sandbox checkout, verify the hosted redirect and signed webhook,
   and check one refund with an authorized test account. Verify any paired
   integration over TLS. Plan service credential scopes and rotation on
   **both** ends; the existing shared service principal is not split here.
3. **Operations and access.** Complete an explicit route-to-permission review
   for every admin write, enable or enforce admin MFA where your deployment
   supports it, and agree on whether a routine password change should revoke
   other sessions. Test concurrent final-coupon redemption with the actual
   staging database engine; local SQLite checks do not prove MySQL lock behavior
   under concurrent load. Set alerting, retention and log redaction policies.
4. **Storage and backups.** Keep sensitive originals private, verify
   entitlement and content checks on staging, and rehearse backup recovery.
   Do not publish raw source archives or logs. Treat access to previous
   exports according to what was actually shared; archive inventory alone is
   not evidence of credential exposure.

## Run the security checks locally

Use a fresh unpacked copy of this package, not an existing installation.
Do not copy in its `.env`, database, keys, logs, uploads or customer exports.
Check the PHP version against the lockfile and enable local SQLite, DOM/XML
and required Composer extensions. Run:

```bash
composer install
bash deploy/run-security-qa.sh
npm ci
npm run build
composer audit --locked
npm audit
```

The test script sets up an in-memory database and local test adapters. It
refuses to run alongside an application environment file. It does not change
any installed server or database. Lockfile advisory scans contact the package
registries, not the application or payment provider.

To check a source package before copying it to a host, from a trusted checkout
run `python3 deploy/check-source-release.py /path/to/release.zip`. This tests
named file exclusions and ZIP integrity; it is not a secret-content scanner.

Before deployment, run `php artisan nextplay:security:preflight` in an approved
release environment with the intended production configuration. It prints
control outcomes, not credentials, and does not connect to the database or
payment service. See the [reference cross-check](NEXTPLAY_SECURITY_REFERENCE_CROSSCHECK.md)
for the disposition of all ten supplied findings.

- The exact security-focused comparison found 222/246 passing baseline checks
  and 254/278 passing candidate checks, with the same 24 baseline failures or
  errors and no new failing identities. Those inherited findings are not
  treated as security passes.
- Chromium browser smoke on the updated dependencies completed signed-in
  checkout, coupon application, long delivery notes, simulated payment return
  and desktop/mobile Order Details. The persisted order and simulated payment
  were both $75.00 USD ($60 merchandise − $6 coupon + $21 delivery).
- Initial lockfile scans reported 113 Composer advisories and seven npm
  findings (including transitive parent entries). The final scanned lockfiles
  returned zero known advisories. Production server services were not scanned.
- [Local checklist and screenshots](qa/security/) provide the authorized
  fixture flow and expected results.

- Full four-shard Laravel comparison: baseline 1,136/1,193, hardened candidate 1,170/1,227; no new failing test identities and 57 inherited failures/errors. Shards were matched by file grouping and used isolated test storage. See [the recorded test identities](qa/security/regression-summary.txt).
- Before a live release, name a human owner and independent approver for each pending control, record dated evidence and any time-limited exception, and sign off on the exact tested artifact. Rehearse restoration of both the database and private media in isolation; agree and record recovery time and acceptable data-loss targets, then compare the measured results.
- Final local security runner: **161 tests, 986 assertions, all passed**.
  All four Nginx sample source checks passed; an actual Nginx configuration
  validation and production acceptance were not performed.
