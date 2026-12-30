# Your Next Gear — twenty-product batches and deferred next batch

The homepage remains the original catalogue-card design. The release changes how the next batch is fetched and how card-only data is queried, rather than the card component, catalogue pricing or detail pages.

## Real browser checks

A local test catalogue contained 65 genuine published products with 65 independently identifiable image URLs. The ordinary Laravel homepage, JSON endpoint and actual card component were used. The first page rendered 20 cards; after a single idle GET for the next batch, the DOM still contained 20 and no picture of a detached product was requested. Show More appended the already-ready batch with no duplicate page request. This repeated as follows:

| User-visible action | Visible count | Distinct next-batch requests received by that point |
|---|---:|---|
| Initial page + idle | 20 | page 2 only |
| Click Show More | 40 | page 2 consumed; page 3 idle |
| Click Show More | 60 | page 3 consumed; page 4 idle |
| Click Show More | 65 | page 4 consumed; no page 5 |

The product IDs stayed unique. Before each click, the highest requested image in this sequential featured fixture was at most 20, 40 and 60 respectively. All 65 did not preload. No unsolicited product detail request was made. Native/no-JavaScript navigation to page 3 rendered exactly its own 20, and page 4 only five. There was no Show More after the last partial batch.

A real phone viewport with Save-Data / 2G requested no idle batch and manual Show More still fetched and displayed exactly the next 20. Clicking during a deliberately delayed prefetch joined its existing request instead of starting another. A deliberately delayed old Featured response could not replace or append after the shopper selected Latest. A simulated temporary HTTP 503 on idle was retried through the real next-page endpoint; the next click recovered and showed 40. Featured, Latest and Best Sellers each reset to an initial 20. A real shared header market change used the independently authored price from the resulting market—GBP £18.90 and USD $42.70—and a fresh 20-item gallery.

## Database projection and payload

An isolated service-level SQL trace on this synthetic database measured 12 statements for the new 20-product batch versus 14 for the old eight-product batch. The first ranking query selects only the 21 candidate IDs (one lookahead ID). The second fetches narrowly projected columns for the 20 actual cards, with compact category/image/tier metadata, the selected currency's general price table, and the rating/SKU/price fields needed to preserve the original card. This avoids the old full product, option-group and detail UI graph. The card view-model has 32 fields rather than 60. A conditional legacy metadata path preserves existing SKU and rating behavior for unusual old products; it is not a new checkout or detail read. Counts are local fixture measurements, not a universal production query guarantee.

An authored synthetic full-description marker was absent from the entire homepage response and the detached-card JSON payload, but remained present in the actual product detail route. The prefetch contains compact rendered HTML/card metadata only; image files are requested by the browser when real cards are inserted and become eligible to load. Market prices are not converted. No live payments, external mail, orders or customer data were used.
