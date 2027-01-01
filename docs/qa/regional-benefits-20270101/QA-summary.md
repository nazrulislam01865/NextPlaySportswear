# Regional benefits, Shop by Sport, automatic artwork — QA

All fixtures were isolated, without production records or payment credentials. No live charge or deployment was performed.

## Release gates

| Check | Result |
| --- | --- |
| Original full PHP suite | 1,654 total; 1,601 passed; 47 failures and 6 errors |
| Integrated broad PHP suite after artwork change | 1,672 total; 1,619 passed; 47 failures and 6 errors; identical failure identities/types to original |
| Final freshly extracted application, after symmetric payment availability correction | 89/89 tests, 1,134 assertions |
| Final payment-focused suite | 22/22 tests, 210 assertions, including signed synthetic webhooks |
| Wider final payment regression | 135/136 passed, 1,422 assertions; sole failure is original unrelated historical direct-order artwork behavior |
| Frontend Node suite | Original 130/141; final 131/142; the same 11 inherited failure identities |
| Production frontend build | Passed (Vite 8.4.5) |
| Native isolated MariaDB migration rehearsal | 11 assertions passed, historical data retained, unique per-currency profiles and lossy downgrade guards |
| Independent automatic artwork integration | 1 test / 28 assertions passed |
| Actual desktop/mobile browser | Passed sports card measurements, actual sale pricing in each region, admin authoring/reopen for coupons/referrals, artwork with and without usable designs |
| Fresh application boot | Laravel 13.48.0, package discovery, routes, views and config cache successful |

The broad integrated PHP suite was launched after artwork source freeze, before the last two payment-view-only guards and merchant fixture adjustment. The exact final application was subsequently tested from the freshly extracted release, including 89 relevant tests and the separately replayed 136-payment-case suite. The original PHP suite's missing GBP merchant opt-in caused one inherited failure; the final test fixture explicitly opts both currencies in without changing production policy. Unrelated inherited failures are not represented as fixed.

## Key verified examples

- 1440 px Shop by Sport starts at 247.19 px, matching Best Selling Team Gear; 390 px both use 174.50 px. One and seven selected sport cards remain square across 11 widths.
- UK and US storefront sale, coupon and reward calculations use independently authored values. Combined checkout produced exactly GBP 18.50 and USD 29.50 in an isolated fixture. Actual SDK request capture verified GBP 13.65 → 1,365 minor units and USD 22.60 → 2,260 minor units in a different fixture, using synthetic Stripe transport. A wrong-currency signed event was rejected. Correct original-order currency settled after a market switch/merchant opt-out, and duplicate delivery did not produce a second receipt.
- Admin GBP and USD referral values, grants, wallet and order history stay separate. Existing unlinked USD entries retain USD; linked historical records preserve actual order currency. The original wallet is not duplicated.
- Use Our Design is visible only for available assigned published designs with a usable original file. Empty/missing/unpublished galleries hide the option and choose Upload by default; direct stale IDs fail, existing owned private cart files remain editable. No manual visibility control or artwork migration was added.

Screenshots in the screens directory are synthetic test fixtures. Actual merchant Stripe test-mode verification on both GBP/USD price books and merchant settings remains a pre-production acceptance step.

## Installation

See docs/Regional-Benefits-and-Artwork-Update.md for admin paths, the two migrations and safe rollout/rollback.
