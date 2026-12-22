# NextPlay: one-table size chart

**Baseline:** `NextPlay-17-Issues-Final.zip`. This follow-up supersedes item 3's previous width-handling decision.

The size chart previously replaced wide tables with numbered sections. The product customizer now displays the original table without cloning, rearranging, or dropping any cells. A chart that fits needs no horizontal scrolling. A wider chart scrolls inside its own area, including by keyboard, without widening the page. Structured and formatted size charts use the same layout rules. Chart tabs, measurement data, images, size selection, checkout, and server settings were not changed.

## Verification and local retest

- Production frontend build passed. The built storefront stylesheet is included.
- Chromium: 24/24 cases passed at 320, 390, 768, and 1440 px. Checked compact charts, wide charts, merged headers, keyboard scrolling, last-column reachability, and no page-level horizontal overflow.
- JavaScript regression: 50 passed and 11 inherited failures, with the same failing tests as the baseline.
- To check manually, open the Jersey & Shorts Size Chart on a wide window and a narrow window. Look for one table, with no “1 of 2” or “2 of 2.” On a narrow window, scroll inside the chart to reach 4XL. On a small chart, confirm there is no unnecessary sideways scrolling.
- Browser check: `python tests/frontend/size-chart-single-table-browser.py` with Playwright and Chromium. The script uses the built stylesheet, chart fixtures, and source wiring checks. It does not run against a live catalog.
- No database migration or deployment.
