# Homepage discovery card-size correction

> Historical audit: the later instruction to align discovery sections with the project-wide shared content width supersedes the fixed 1360px shell measured here. See [Shared alignment](SHARED-DISCOVERY-ALIGNMENT-AUDIT.md) for current behavior.

This is the latest size-only follow-up to the existing homepage release. It changes only the Find Your Game and Shop by Category body containers and their card geometry. Those sections now opt into shared centrally defined editorial width/gutter/card-spacing settings. The rest of the homepage continues to use its existing commerce container and central type system.

## Why the screens differed

The previous release allowed the standard storefront container to expand to 90% of the viewport (up to 1800 CSS px). The supplied reference caps its discovery section at 1360 CSS px, with different responsive gutters. At a 1673px CSS viewport, a 1505.69px versus 1360px shell enlarged every photo and changed row heights. The reference lead photo also follows the paired supporting-row height rather than a rigid approximate image aspect ratio.

The updated build uses the same reference shell, gutters, 3-column sports grid, 4-column editorial category mosaic, media ratios and row reservations. Caption floors reserve the original space without overriding the shared text size or clipping actual longer catalogue labels. The lead image now shrinks within its card if the real caption needs additional room.

## Independent measurements (CSS pixels)

Measured actual prototype assets and the exact production build with a real seven-selection catalogue fixture. The prototype and built project used identical viewport width and browser zoom. Because the two existing project banners and shared header are intentionally preserved, absolute document scroll offsets and reference typography/copy are not treated as equivalent.

| Viewport | Reference shell | Previous shell | Corrected shell | Reference / corrected sport card | Reference / corrected lead category card |
|---:|---:|---:|---:|---|---|
| 2048 | 1360 | 1800 | 1360 | 442.66 × 381.59 / same | 672.50 × 750.33 / 672.50 × 750.50 |
| 1673 | 1360 | 1505.69 | 1360 | 442.66 × 381.59 / same | 672.50 × 750.33 / 672.50 × 750.50 |
| 1440 | 1360 | 1296 | 1360 | 442.66 × 381.59 / same | 672.50 × 750.33 / 672.50 × 750.50 |
| 1024 | 944 | 921.59 | 944 | 304 × 262.06 / same | 464.50 × 542.33 / 464.50 × 542.50 |
| 768 | 720 | 720 | 720 | 229.33 × 197.69 / same | 352.50 × 450.95 / 352.50 × 451.16 |
| 390 | 362 | 358 | 362 | 260.63 × 248.20 / same | 176 × 218.52 / 176 × 218.53 |
| 320 | 292 | 288 | 292 | 210.23 × 200.22 / same | 141 × 208.38 / 141 × 208.39 |

All sports image/card dimensions matched to the precision measured. All category card widths, image widths, gaps and shell edges matched. The largest remaining category height difference was 0.21 CSS px across these seven viewports (fractional-pixel grid rounding). At 1673 the main photograph was 672.5 × 665.5 rather than the previous 745.34 × 737.95, versus reference 672.5 × 665.33. The real seven cards, images and spacing were compared, not only the lead card.

## Regression
- 16 additional selection/layout scenarios checked 7/8/9 selected categories and 3/4/7/10 selected sports at desktop and phone widths. Former tiles retained their size and position on the desktop; mobile preserved its original pairs and changed only the expected unmatched final tile. Real long lead and supporting captions were not clipped at any of the four tested desktop/phone sizes.
- Temporarily changing the centrally defined discovery max-width token from 1360 to 1200 resized exactly the two opt-in sections, not campaign, gear, header or footer. Restoring the token restored the original geometry. The existing centralized hover token still controls the category photo.
- Both protected banners and the 16 product-card DOM signatures and dimensions matched the previous release at all seven widths; the header/footer geometry and all eight other homepage body-section dimensions also matched. The header DOM also matched at identical scroll states after accounting for the URL-encoded local test-port in its login redirect; its source and actions were not modified. Vertical placement of subsequent sections changes normally as the corrected cards change page height.
- No new horizontal document overflow, JS errors or unsuccessful local HTTP requests in these final independent measurements. The phone sports strip remains horizontally swipeable internally as intended.

## Browser evidence
The before/reference/after JPEGs use the same screenshot scale in each panel. The project screenshots are actual rendered synthetic catalogue fixtures, not fabricated design images:
- category-size-1673.jpg (desktop)
- category-size-768.jpg (tablet)
- category-size-390.jpg (phone)
- sport-size-1673.jpg (desktop)

Real installed fonts, theme colors, CMS names/items/counts and merchant-supplied images remain in use. This is a measured card-geometry match, not a claim every pixel of the central project UI is identical to the reference's independently styled text or sample product data.
