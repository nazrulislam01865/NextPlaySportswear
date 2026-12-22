# Cross-check against the supplied security documentation

Reference: the Markdown files in NextPlay_Security_QA_Improvement_Package.zip.
The findings register, assessment, acceptance criteria, QA plan, threat model,
roadmap, operations runbook, ASVS mapping and governance material were used
as review inputs. Reference scripts, prompts and Claude settings were not
executed, merged or used to replace existing project instructions. This is
evidence for this candidate only, not a compliance or live-host sign-off.

| Register item | Disposition in this delivery |
|---|---|
| NP-SEC-001 Test database safety | Implemented and locally verified. The fresh-extract wrapper isolates in-memory SQLite; PHPUnit rejects non-memory, cached and URL-overridden test configuration and uses unique nonproduction cache paths. Keep separate OS accounts and restricted workspace access. Claude hook installation was not verified; a hook is not an OS-level guarantee. |
| NP-SEC-002 Permissive script CSP | Keep open. Private routes now have stronger cache and referrer behavior. Removing inline/eval allowances immediately could break Alpine and hosted checkout. Inventory directives, stage a report-only policy, and test critical screens before enforcing. |
| NP-SEC-003 Shared integration principal | Partially improved. HTTPS, no redirects and sanitized diagnostics were applied to the reviewed outbound paths; local tests checked the existing auth and throttling wiring. Per-operation credentials, rotation and any signing change require a coordinated rollout with the paired system. |
| NP-SEC-004 DB fallback | Release preflight added. It flags a default privileged user or missing password for network databases without logging values or connecting. Production credentials, grants and firewall configuration were not changed. Verify least-privilege grants and keep production migrations separate. |
| NP-SEC-005 Cookie settings | Secure now defaults on in production. Preflight flags insecure overrides and checks HttpOnly and SameSite. Verify actual HTTPS responses through the deployed proxy/CDN; local checks are not production proof. |
| NP-SEC-006 Email verification | Keep open as a rollout choice. Existing OTP and signed-link mechanisms remain intact. Preflight flags the disabled signed-link setting; it was not silently enabled because email delivery and legacy accounts need validating first. Recovery rejection feedback was normalized. |
| NP-SEC-007 Public media/SVG and private downloads | Partially improved. Private preview checks use real stored content, bound inspection size, and enforce private paths. The shipped Nginx sample allowlists public raster paths. Production routing and the complete public SVG ingestion policy still require staging evidence. |
| NP-SEC-008 Administrator MFA | Open production gate. No enrollment or recovery workflow was added and no external IdP was assumed. Enforce administrator MFA and verify recovery before signing off. |
| NP-SEC-009 End-to-end authorization coverage | Strengthened, not exhaustive. Specific admin grants and private download boundaries were improved, and payment handling was tied to order ownership. Representative roles and resources passed synthetic tests. Continue the full sensitive-route and admin role matrix. |
| NP-SEC-010 Production controls | Not verified from an archive. Release hygiene, local tests and sample configuration were updated. Production TLS/CDN, database and Redis isolation, secret custody, MFA, monitoring, backups and real provider configuration require operator evidence. |

## Added, retained, or omitted

- Added the clean release verifier, local security runner, production
  configuration preflight, secure cookie default, targeted code fixes and
  dependency updates.
- Removed runtime logs, storage data, caches, a nested project archive and
  unreferenced public QA mockup pages from delivery. The original upload was
  not changed. Keep the existing server's uploaded media and private storage.
- No duplicate implementation needed for signed webhook checks, checkout pause,
  separate admin/customer guards, or existing ownership policies. No generic
  Claude shell guard was installed and project instruction files were not
  overwritten. Use separate workspace/OS privileges for real isolation.
- Under the supplied acceptance criteria, production sign-off is **blocked
  pending evidence** for applicable P0 items, notably administrator MFA,
  production database grants, and a demonstrated restore. Keep unverified
  items open and run the separate staging provider checks.

## Acceptance criteria: disposition by ID

**Local evidence** means the stated candidate check passed in an isolated
fixture. **Partial** means some behavior was checked but the supplied
acceptance criterion is broader. Neither means production sign-off.

| Reference ID | Evidence and remaining work |
|---|---|
| SEC-P0-001 | Partial: the runner and default database guard were tested; separate OS credentials, network denial and secondary connections are not certified. |
| SEC-P0-002 | Local evidence: isolated SQLite in-memory and distinct cache paths. |
| SEC-P0-003 | Open: agent-wide deny policy and a loaded Claude hook were not verified. |
| SEC-P0-004 | Partial: this release excludes secret/data paths; verify the actual workspace and operator identity have no production access. |
| SEC-P0-005 | Partial: configuration preflight checks account settings; real grants and network restrictions were not observed. |
| SEC-P0-006 | Open: administrator MFA and recovery, including external IdP evidence. |
| SEC-P0-007 | Local evidence: representative separate guards and protected routes; production identity settings were not tested. |
| SEC-P0-008 | Partial: representative order, quote and file ownership checks; all-resource coverage is not complete. |
| SEC-P0-009 | Partial: route-policy fixes and role cases; complete admin route/write matrix remains a release task. |
| SEC-P0-010 | Open: encrypted backup records and demonstrated restore. |
| SEC-P1-001 | Local evidence: verified fixture totals and server-side amount/coupon calculations. |
| SEC-P1-002 | Partial: fixture idempotency and atomic order/coupon updates; true deployment-engine concurrency not tested. |
| SEC-P1-003–004 | Local evidence: representative fake webhook/signature, payment-state and duplicate cases; actual provider sandbox and webhook configuration remain open. |
| SEC-P1-005 | Open: coordinated credential scope, replay controls and rotation. |
| SEC-P1-006 | Partial: integration middleware, throttling and targeted diagnostics checked; live caller/store limits not measured. |
| SEC-P1-007 | Partial: representative private-file paths and non-caching checks; all storage/download endpoints and deployed aliases require staging evidence. |
| SEC-P1-008 | Partial: preview/content boundaries tested; not an exhaustive file-upload corpus or malware-scanner certification. |
| SEC-P1-009 | Partial: Secure default, configuration gate and local session tests; verify cookie attributes through production-like HTTPS. |
| SEC-P1-010 | Partial: representative recovery/verification tests; separate OTP lifecycle and deployed send/log controls remain to verify. |
| SEC-P1-011 | Open: CSP report-only transition, acceptance, and owner/expiry for any temporary exception. |
| SEC-P1-012 | Partial: certain integration diagnostics are minimized; all log/event/URL surfaces and retention are not verified. |
| SEC-P1-013 | Partial: release structural hygiene verified; ongoing CI secret scanning and full content/hosting custody review remain. |
| SEC-P1-014 | Local evidence: both updated lockfile audits returned zero known advisories at this run. |
| SEC-P2-001 | Partial: selected security-event existing source reviewed, but no complete production event inventory. |
| SEC-P2-002 | Open: alert delivery and incident ownership. |
| SEC-P2-003 | Open: multi-instance rate-limit store and behavior. |
| SEC-P2-004 | Open: retention, deletion and export governance across production. |
| SEC-P2-005 | Open: incident exercise and rotation rehearsal with owner. |
| SEC-P2-006 | Open: protected release pipeline, secret scanning and retained CI evidence. |
| SEC-P2-007 | Open: host and network hardening evidence and operator approval. |

The ASVS mapping is a verification target. This cross-check does not confer
an ASVS level, PCI status, or an external security certification.
