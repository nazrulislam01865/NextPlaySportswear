# Homepage discovery: absolute reference card sizes

> Historical measurement from the preceding release. The newer instruction to align both discovery sections with the project-wide shared page width supersedes the fixed 1360px shell described here. See [Shared page alignment](SHARED-DISCOVERY-ALIGNMENT-AUDIT.md) for the current implementation and verification.

This follow-up supersedes the older wide-commerce-shell measurements for Find Your Game / Shop by Sports and Shop by Category. It addresses the user's screenshot comparison in which the original prototype tiles were physically narrower than the implemented category tiles on the wide desktop.

The two discovery sections now share the prototype's 1360 CSS-pixel maximum and responsive total inline spacing (80px on desktop, 48px at widths up to 1000px, 28px up to 700px). The normal site-wide commerce shell, two existing homepage banners, product cards, header/footer, and remaining sections are not resized. These are centrally declared opt-in geometry variables in the storefront theme, not a second typography system. Both sections produce the same reference gaps (sports 16px / category 15px on desktop, 10px on phones).

The first category tile contributes a square intrinsic size to its two-row editorial grid, then occupies the actual resolved grid height minus the prototype's footer clearance. Supporting captions reserve the reference's minimum height, including the taller first supporting row at measured narrow viewport thresholds. Existing Expose typography, role weights and line heights, dynamic category labels/counts, and central surface/hover styles remain unchanged. A longer merchant label or a changed central font scale can naturally expand a caption instead of being clipped to a hard-coded line height. The existing real seven-to-nine selection layout and unlimited sports list are retained.

## Measured final production CSS
Independent Chromium opened the supplied prototype HTML/assets, then the real local Laravel homepage using the final production asset manifest and actual isolated catalog records corresponding to the seven reference category positions and first three sports. Measurements below are in CSS pixels, not physical screenshot pixels. Max delta is the largest absolute difference across both sections' shell positions/widths, grids, and every compared card and image x/y/width/height relative to its grid; it is not a whole-page screenshot/typography difference.

| Viewport | Reference shell width | Actual shell width | Reference lead card W × H | Actual lead card W × H | Sport W × H, both | Max delta |
|---:|---:|---:|---|---|---|---:|
| 1673 | 1360 | 1360 | 672.50 × 750.33 | 672.50 × 750.50 | 442.66 × 381.59 | 0.34px |
| 1440 | 1360 | 1360 | 672.50 × 750.33 | 672.50 × 750.50 | 442.66 × 381.59 | 0.34px |
| 1024 | 944 | 944 | 464.50 × 542.33 | 464.50 × 542.50 | 304.00 × 262.06 | 0.34px |
| 1000 | 952 | 952 | 468.50 × 546.33 | 468.50 × 546.50 | 306.66 × 264.34 | 0.34px |
| 768 | 720 | 720 | 352.50 × 450.95 | 352.50 × 451.16 | 229.33 × 197.69 | 0.38px |
| 701 | 653 | 653 | 319.00 × 425.58 | 319.00 × 425.78 | 207.00 × 178.44 | 0.38px |
| 700 | 672 | 672 | 331.00 × 353.30 | 331.00 × 353.31 | 483.83 × 460.78 | 0.06px |
| 390 | 362 | 362 | 176.00 × 218.52 | 176.00 × 218.53 | 260.62 × 248.20 | 0.06px |
| 320 | 292 | 292 | 141.00 × 208.38 | 141.00 × 208.39 | 210.23 × 200.22 | 0.06px |


All nine actual browser comparisons passed without horizontal overflow. Sport geometry matched exactly to measured browser precision at every tested width. The largest category difference was 0.38 CSS pixel at a tablet width, resulting from fractional reference text-box rounding; the desktop maximum was 0.34 CSS pixel. For the 1673/1440 desktop reference the lead photo is 672.50 × 665.33px; the implementation measures 672.50 × 665.50px. The first supporting tile is 328.75 × 367.66px in the reference and 328.75 × 367.75px in the implementation. There is no horizontal size discrepancy.

This is a card-geometry verification, not a promise that different merchant-uploaded photos, live product counts or the project's centrally configured fonts match demonstration text or artwork pixel-for-pixel. The test used no live account, customer/order data, payment or email.
