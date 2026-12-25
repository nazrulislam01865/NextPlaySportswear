# NextPlay — left-aligned mega-menu images

The wider sport-card media container was reserving enough space for landscape artwork. Square and portrait artwork used object-fit: contain but the default centered object-position shifted the visible image right of its category label.

Changed the desktop menu photo and configured icon fallback alignment to left/start, including the existing loading frame. Preserved original photo proportions, maximum image dimensions, category hierarchy, text-only collection headings, image shimmer, 180 ms hover entrance, keyboard/reduced-motion handling and mobile layout. Only the desktop menu CSS and focused regression test changed; the production bundle was rebuilt. No category data, database change, migration or deployment.

## Verification
- 37 real Laravel storefront browser checks at 1440, 981 and 390 pixels, including square/portrait/landscape synthetic fixtures and existing photos; left boundary of image/media matched category label within 1 CSS pixel, object-fit contain retained. Loading, failed-image recovery, hover, mobile and reduced-motion checks passed. The colored rectangular fixture artwork in the evidence is test-only and not shipped to public assets.
- 15 focused JavaScript tests passed, including explicit left alignment.
- Vite production build and manifest validation passed.
- Prior full regression still applies to the earlier code; no full regression rerun for this scoped CSS change.
- Overlay onto the current NextPlay project; keep .env/storage/uploads/database and existing source control. Updated compiled assets are included.
