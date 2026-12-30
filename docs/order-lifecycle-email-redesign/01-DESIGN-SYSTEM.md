# 01 — Immutable design contract
## Reference and sizing
Use the screenshots in the gallery as source of truth. They are scaled captures, not four different native email widths; compare at normalized body width. The artwork body is ~756 px in its 1264 px image, dispatch ~822 px in its 1375 px image, staff payment ~443 px in a 754 px image, staff order ~390 px in a 668 px image. All are approximately 60% of the screenshot width. Existing customer-order frame is 640px max; verify the intended native width against reference by scaling the card, not copying raw capture pixel measurements. Existing shared components are the starting point. Proposed target at 640 CSS px: 26–27px inline body padding, 22–26px top/bottom; 3px orange top rule; 6–7px small outer radius; wordmark ~166px wide; logo band ~60px; 25–26px bold title; 14px body / ~1.5 line height; section headings 17–18px bold; 12–13px labels; 16–20px amounts; 15–16px panel inner padding; 20–26px between sections. These are estimates, not a claim of exact native measurements; tune via comparison. No global storefront CSS changes.

| Element | Starting token (verify visually against reference) |
|---|---|
| surrounding canvas | #EDF1F4 |
| card | #FFFFFF |
| headings, primary text | #11243C / existing navy token |
| muted text | #41536C |
| border | #DCE5EF |
| soft summary / step panel / footer | #F3F5F8 |
| orange CTA / top accent | #C44D24 |
| amber warning | #FCF6EB, #F0D4B1 border, #80520A text |
| paid/shipped badge | #E7F3EB with #BFE1CB border, #216A3D text |

Match screenshot structure, white space, row order, section borders, text alignment, image placement, typography, button labels, and colors. Primary CTA orange solid white bold, modest radius; dispatch secondary CTA outlined navy. Flat, no shadow, no icon header, no gradient, no extra title, badges, social links, card substitutions, marketing copy or extra decorative graphics. Navy wordmark with existing orange chevrons: use active approved branding through TransactionalMailBrand, not screenshot crop. Preserve branding configuration. In email body never put mock To, Subject or attachment chips; these are MIME/client chrome. Use actual attachment metadata, not fake attachment controls.

## Technical rendering
HTML email: nested presentation tables, cellpadding/cellspacing explicit, inline critical CSS, 100% fluid width plus MSO 640px table, intentional mobile stacking at <=440px; retain all labels and values. No JS, flex/grid dependencies, Vite assets, viewport overlays or external fonts. Respect image-disabled clients and meaningful alt; use safe public HTTPS product/brand URLs. Private artwork never public; authenticated route or authorized vetted small inline thumbnail supported by transport, with visible filename and account CTA if blocked. Avoid unsupported data URI/SVG; test E2A and SMTP. Don't attach screenshots to production mail. Latest scope: internal/forwarding only. Keep actual content text selectable, no screenshot as body. Render text alternative for all redesigned flows, retaining essential data and CTA URLs.
Use existing shared components if possible, creating staff-only frame/footer or read-only reusable primitives without changing customer frame output. Avoid changing unrelated notification-layout; scope new visual settings or new components. Include responsive tests at 320/390/440/640/1024 CSS px, long names/filenames, multi-line orders; native email clients may differ and are not guaranteed pixel-perfect. No visible prototype modification; compare rendered HTML to frozen image at same normalized card width.
