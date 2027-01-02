# Local QA evidence — 2027-01-02

All figures are isolated test/fixture readings, not production measurements. Screens use synthetic account and category data. The owner's recording and screenshots were used for diagnosis, not redistributed.

| Area | Evidence |
|---|---|
| Shared sticky layout | Actual baseline product page reverse 8 px caused 104 px Price Summary jump; candidate max gap error 0.50 px over sampled animation frames. Expanded reference/control harness 104 px original vs approximately 0.01 px corrected; reduced motion = no transition. Actual PDP desktop/mobile, six help/guide routes, Bulk Quote, dense Categories and Products with 32 fixture categories/products passed sampled rail/summary motion; dense left rail gap 16 px, max error 0.01 px. |
| Region checkout | 52 final focused PHP tests, 812 assertions; 63 independent endpoint assertions. Real HTTP signed-in GBP/UK and USD/US through Review; all four Chromium runs (390 and 1440) passed with only +44/UK or +1/US, old foreign addresses excluded, separate/split delivery and billing; £27.30 / $45.20 fixture totals unchanged. Zero uncaught JS errors. |
| Referral/coupons | Actual forms in GBP mobile and USD desktop reached Review with two line items and retained separate billing. PHP real-route tests verify signed regional referral, coupon/discount and reward issuance exactly once on verified completion, distinct prices and payment eligibility. No real charge, order or external email; all created order/payment fixtures are isolated test data. |
| Sports menu | Real admin save / warm / reorder / rollback and fallback, 2 PHP tests / 37 assertions. Desktop 1440 and mobile 390 actual interactive rendered menu ordered all seven selected sports; nested links work, no JS error or clipping. Four broader expectation failures reproduced on uploaded baseline. |
| Email | Final Mail + customer reset + admin bulk quote group 70 tests / 1,264 assertions; initial mail route and queue checks simulate provider acceptance and rejection, no duplicate send, no commit/rollback leak. Loopback SMTP capture accepted one diagnostic. Final 16 Chromium renders of actual OTP, password reset, customer order and internal support HTML at 390/1280, two logo sources. Actual public media GET verified PNG bytes; missing and unsupported uploads fall back without remote probes. |
| Frontend | Production Vite build passed. JavaScript checks use authored source and fresh compiled assets; existing baseline failures retained. |
| Broader comparison | Untouched archive: 1,699 tests, 1,655 passing, 38 failures, 5 errors, 1 skip. Final independent clean extracted run: 1,713 tests, 1,669 passing, same 38 failures, same 5 errors, 1 skip, 24,814 assertions. Zero new failure identities or failure-type changes. |

No dependency, Redis, queue, mail config or schema migration changes. No production contact. Local mail handoff is not real inbox delivery. Manual verification of existing actual provider configuration and public logo URL remains separate from this package. Screenshots are Chromium, not actual Outlook/Gmail/Apple Mail; inbox image loading policy and mobile mail-client rendering remain unverified.

The adjacent JSON files contain machine-readable browser results.

## Final release gates

- Final related suite: 155 tests, 154 passed, 2,313 assertions; the lone alternate-label assertion was also present in the input.
- Fresh extraction: 58/58 focused, 1,447 assertions; config, route and view caches compiled; 2,194 application, asset and test files matched frozen source byte for byte. PHP 8.4.27 and Laravel 13.48.0.
- Intermediate combined run overlapped parallel fake-storage tests and reported two additional missing-file branding assertions. Both passed in an independent 18-test / 148-assertion branding rerun; the final complete extracted suite, run alone, reproduced neither. This final clean comparison is authoritative.
- Final JavaScript: 147 tests, 135 passed, same 12 inherited failures as baseline (144 tests, 132 passed). All 3 new tests passed.
- Detailed failure identities (not raw log contents) in baseline-result.json and final-result.json. No new migrations.
