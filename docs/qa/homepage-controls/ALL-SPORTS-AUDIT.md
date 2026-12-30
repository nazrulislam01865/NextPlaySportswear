# Find Your Game — all selected sports

Historical test dimensions: the subsequent size correction retains the behavior checked here, while adopting the exact reference discovery width. See DISCOVERY-CARD-SIZE-AUDIT.md for current dimensions.
The homepage no longer truncates the selected sport list. The three-across desktop grid uses the original card width, aspect ratio and shared central container even when additional rows or a partially filled last row are present. Phones keep the original horizontally swipeable card sequence and layout.

An independent authenticated browser selected and saved 3, 4, 7, 10 and **54** real sports in an isolated catalogue, then reopened the saved editor and inspected a separate guest storefront. Selection beyond both previous limits (32 and 48) was preserved. All visible cards linked to their own categories and preserved the saved order; no fabricated items were added.

| Viewport | Card width × height at every tested selection size |
|---|---:|
| 1673 px | 491.2 × 423.5 px |
| 1440 px | 421.3 × 363.2 px |
| 390 px | 257.8 × 245.5 px |
| 320 px | 207.4 × 197.5 px |

The 54th sport's image had not been fetched initially on desktop and phone; it decoded when scrolled/swiped into view. Its actual child collection was queried only after the shopper opened that sport. The valid child link and count appeared, and the full original sport destination remained available after successful preview. Both desktop and phone's All Sports chooser contained 54 real entries. Independent checks also exercised failed/empty previews and custom override destinations. No horizontal document overflow or browser page error was observed during the completed sports scenarios.

The files find-your-game-seven.jpg and find-your-game-ten.jpg show real in-viewport screenshots of the local synthetic catalogue. No production records or external services were used. The sports child preview loads only its bounded set of collections on demand; the original full collection route remains available to reach every child.
