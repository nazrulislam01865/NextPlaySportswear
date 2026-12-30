# Independent final visual acceptance

Candidate: final local production build, prototype-shaped synthetic records, UK/GBP. No production site or real customer data used. Four viewport widths: 1673, 1440, 390, 320 CSS px. Compared actual browser section images after scroll/decode to all eight owner-supplied references and the live-prototype CSS. Reference raster-to-CSS normalization: 1674 / 1360 ≈ 1.231; the 2048 raster screenshots represent a roughly 1664–1673 CSS px page, not a 2048 CSS px page.

## Result
PASS visual acceptance for all ten requested body sections. All four viewports retain the sequence sports / categories / products / campaign / process / bulk / kit / why / help / newsletter; exactly 10 sections, document scroll width equals viewport; no uncaught page errors or local HTTP 4xx/5xx responses. The hero/banner/shell and product-card internals intentionally follow the original application, not the prototype. Independent QA of their unchanged output is covered by the main regression lane.

| Section | Verified |
|---|---|
| Find your game | UK Football, Basketball, Baseball; three exact photos at 442.7×381.6 desktop; starts x156.5/615.2/1073.8, matching normalized reference positions. On mobile native horizontal snap strip; offscreen baseball image fetched/decode passes after scroll into view. |
| Shop by category | Exact seven photos and layout, sports uniforms 672.5-wide, adjacent cards 328.8-wide; bottom pairs 672.5-wide. 390 mobile first six photos 176×153, last 362×144.8; 320 first six 141×122.6, last 292×116.8. |
| Your next gear | Reference pale full-width showcase, three tabs and eight initial canonical product cards on desktop (326.5×4). Two canonical cards per row at 390; single card per row at 320 to prevent original card content/action clipping rather than changing card internals. |
| Seasonal campaign | Exact main and three lower campaign photos, lower cards 445.3×190, correct priority and overlays; desktop and phone 2+1 lower cards. |
| Design to game day | Five exact photos, five equal 259.2×216 desktop tiles, numbered captions, #03 highlighted, approval strip and actual CTA; stacked on phone. |
| One team | 50:50 navy split with original process photo (1360×455.5), actual quote CTA; stacked phone. |
| Complete your kit | All five exact photos verified loaded and visible, correct sequence, five 260px-wide desktop, two across phone. Stale compiled-view placeholder issue absent after clean final rebuild. |
| More than just sportswear | Exact original sewing photo and 3 content statements, 50:50 1360×441.7 desktop; stacked phone. |
| FAQ / quick help | Six real FAQ rows, five help destinations; 1.2:1 desktop, stacked phone; FAQ interactive and opens/closes. |
| Newsletter | Pale band, real existing newsletter action; actual input/button, no prototype dummy form message. |

Controls at all four widths: Explore Collection, Request a Bulk Quote and Subscribe have navy rgb(11,28,52) text on orange rgb(246,106,50); Start Your Order white on navy, resolving earlier inherited cascade contrast mismatch. Theme palette centralized within homepage studio and typography inherited from project Expose family. No extra visible content blocks inserted.

Media integrity: all 20 canonical originals SHA-256 exact (15 installed, 5 already identical in baseline, reused); 30 local derivative variants present. All 26 presentation image render instances decoded at desktop; 25 initial decoded on phones, actual scroll-to-Baseball confirmed final 26th 480w derivative loaded on both phones as expected (deferred lazy load). No placeholder images in reference-shaped category records; actual admin-provided overrides may intentionally replace defaults. No external asset dependency.

Protected differences: actual product catalogue, count, currency, price, availability and article/admin data vary; no fabricated product data; product cards remain canonical. Exact photo correspondence and normalized geometry confirmed, not a claim of identical pixel hash under different data/font/card/browser conditions. A stock fixture can legitimately omit unavailable or disabled categories. Synthetic alias records can display equal sport labels for distinct real category links; fixture taxonomy not a visual placeholder.

Evidence was collected on the isolated release fixture. Test databases, browser logs, private sessions and customer records are not included in this package.
