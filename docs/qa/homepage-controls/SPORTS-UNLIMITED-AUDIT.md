# Find Your Game: all selected sports

## Implementation and scope
- Every real, reachable sport selected in Homepage Management now appears as a homepage card in the saved order. No application-level fixed sport count limits the editor, card resolver, or the rendered list. The existing automatic mode uses the real eligible sports.
- The original three desktop grid columns and card aspect ratio remain exactly as before, independent of count. Later cards create rows; the final one or two cards keep their normal size and left alignment. The existing mobile swipe rail preserves card width and makes every card reachable without increasing the page width.
- Sport names, media, links and CTA overrides remain data-driven. The original All Sports chooser remains an additional navigation path, not the exclusive location of overflow items. The two banners, header/footer, product cards and category mosaic were not redesigned.
- Only a clicked sport requests its child collections. The first HTML render contains the selected cards and their real direct browse links, not all sport descendants. The central shared image loader and lazy responsive images remain in use. The endpoint retains existing catalog visibility, market identity and throttling; an empty or failed preview leaves access to the full sport collection. A populated preview includes actual stocked direct child categories and also keeps access to the full sport, even if more child collections exist than the bounded preview shows. An explicit merchant override remains a normal direct link.

## Browser verification
On the actual local Laravel application with independent database records and compiled production CSS, 24 distinct combinations passed:
- 3, 4, 7 and 10 selected sports at 1673, 1440, 390 and 320 px.
- 1, 2, 33 and 49 selected sports at 1440 and 390 px.

Measured card dimensions were approximately 491.2 × 423.5 px at 1673, 421.3 × 363.2 at 1440, 257.8 × 245.5 at 390, and 207.4 × 197.5 at 320. Every existing and additional card kept the same measured width and height as the corresponding three-card reference. The desktop three-column coordinates and single mobile rail were verified; the page had no horizontal overflow, and each selected card had a unique real destination and a corresponding dialog trigger. The final production build rechecked the original three-card geometry plus all 33 and 49 selected sports on desktop and mobile. Its compiled discovery stylesheet is byte-identical to the stylesheet used for the other count checks.

The last distant card's image was not requested during initial page load; scrolling to it decoded its image. No sport-preview request was sent until a sport was clicked. The final compiled browser checks also passed:
1. Opening the 49th selected sport loads a real stocked child category with a correct count and working direct category URL, and preserves the full sport link.
2. A real sport with no stocked children retains its own direct category link.
3. A simulated failed child-preview HTTP request shows an availability message and leaves the direct link usable.
4. The All Sports chooser contains all 49 selected records.
5. The merchant-defined custom destination and CTA bypass the generic dialog normally.

No uncaught JavaScript errors were observed in the final checks. The captures use test-only category/product records and the existing homepage imagery; no demonstration cards, fake catalog data, or fixture files are added to the production storefront. No live customer, order, payment or email was touched.

## Visual evidence
- [Ten selected sports, desktop](sports-ten-desktop.jpg)
- [Tenth selected sport reached by the original mobile swipe rail](sports-ten-mobile-last.jpg)
