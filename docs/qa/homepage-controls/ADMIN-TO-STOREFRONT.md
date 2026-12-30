# Homepage controls: what changes on the storefront

Go to **Home Page Control → Overview** in the existing NextPlay admin. Edit the named section, save it, and reopen the storefront in the market you are checking. The section visibility switch controls publication. The body follows the prototype's fixed sequence; the hero/slider keep their existing order controls.

| Homepage area | What its editor controls | Actual source/action |
|---|---|---|
| Find Your Game | Heading, introduction, link, automatic/manual sports selection and selected order | Storefront-visible category records; sports and available child collections link to catalogue destinations. |
| Shop by Category | Heading, introduction, link, automatic/manual category selection and selected order | Real category records and their counts; disabled/inaccessible records never become dummy tiles. |
| Your Next Gear | Gallery title, description, catalogue link, load-more label, gallery visibility | Existing Featured / New Arrivals / Best Sellers & Picks rows control each tab's title and visibility. Product cards and their prices still use the actual catalogue. |
| Season Campaign | Main title, eyebrow, copy, button and photo; the three promotional tiles' editorial fields and destinations | A custom link follows its URL. A linked category without an overriding URL opens the actual category preview. |
| From Design to Game Day | Heading, description, ordered steps/photos, how-to and order buttons, approval heading and explanation | Existing process images, saved links and actual ordering page. A default link to a hidden section uses the corresponding working page instead. |
| Built for Teams | Eyebrow, heading, description, photo, audiences and action | The default quote action leads to the working bulk quote page, not an imitation submission. |
| Complete Your Kit | Heading, description and linked category tiles | Unavailable records are not shown. A direct destination overrides the optional preview. |
| More Than Just Sportswear | Heading, introductory copy if specified, image, value statements and action | Stored editorial text and link. |
| Good to Know & Quick Help | FAQ entries and quick-help heading, visibility, cards, labels, URLs and icons | Native accessible FAQ panels and the actual chosen help destinations. |
| Stay in the Game | Heading, introductory copy, email placeholder, button text and visibility | The existing newsletter handler validates and records subscriptions. No separate subscription list. |

The lead banners, global header/footer, category directory/detail pages and the product-card internals are not part of this redesign. Existing shopper records, email transport and payment logic are not altered. The newsletter form is not shown when its section is disabled; the subscription service remains available to other existing forms. The gallery's JSON route respects the same availability as the initial page.

## Regression checks

`tests/Feature/HomepageEditorialBindingsTest.php` exercises these public Laravel routes using an isolated, in-memory database. It checks custom editorial values, actual newsletter subscription persistence, independently disabled tabs and gallery, stable campaign slots with responsive media, and working fallback destinations when a referenced section is turned off.
