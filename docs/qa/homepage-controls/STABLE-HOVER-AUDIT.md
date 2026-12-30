# Homepage interaction correction

Final compiled application tested using real Chromium pointer, focus, keyboard, and touch events, with local test data.

## Button feedback

On the preceding delivered build, a stationary pointer just inside the lower edge of each of Request a Bulk Quote, Subscribe and Explore Collection repeatedly lost its hit target: 37 of 75 sampled animation frames. A pointer centered on those buttons moved their rendered bounds by 1 CSS px during hover. Text contrast temporarily fell to 3.98:1. That combination explains the reported flashing.

The current build passes the same position tests on all three controls: lower-edge and center (six trials), each with one hover entry, zero lost-hit frames, zero CSS px of movement, no background-color reversal, and a return to the normal state after pointer departure. The actual configured test palette has contrast of 4.86:1 in the normal state and at least 4.86:1 throughout transition to 5.46:1 in the settled hover state. These measured colors are from central theme settings, not new local styling overrides.

## Photo interactions

Both a real Complete Your Kit tile and the main Get Game Ready campaign use the smooth existing visual interaction scale of 1.025, up from no photo scaling in the prior release. Only the inner media moves; card bounds, campaign overlay and content remain stable. Reduced-motion settings suppress the zoom. The hovered and normal settled states are [captured here](hover-stable-actual-captures.jpg); frame-by-frame measurements establish the stability rather than relying on the static captures.

## Existing behaviors

- Keyboard focus remained visible with the shared 3px outline; focus did not move control bounds.
- The real quote destination returned HTTP 200; the campaign CTA navigated to the existing Sports anchor.
- A real kit tile opened its existing category action and closed normally.
- Invalid newsletter email was blocked before submission. A valid local test address generated one POST, one stored subscriber, and the normal success response. No external email was sent.
- Touch-width 390 CSS px did not retain a sticky hover state or cause horizontal overflow.
- No uncaught JavaScript or failed local asset requests were seen in these runs.

## Central content alignment

This release also implements the revised instruction to align Find Your Game and Shop by Category with the rest of the homepage, while retaining the proportional grid and media layout. See [the shared alignment audit](SHARED-DISCOVERY-ALIGNMENT-AUDIT.md).

Independent browser measurements covered six viewport widths. The shared content shell (including Your Next Gear) measured 1505.69, 1296, 921.59, 720, 358, and 288 CSS px at 1673, 1440, 1024, 768, 390, and 320 CSS px respectively; all discovery section edges aligned with the other home body sections. Both protected banners and original product-card dimensions matched the prior released build. Across the four 1673/1440/390/320 widths, all sixteen seven/eight/nine-category and three/four/seven/ten-sport scenarios retained real ordered items, expected layouts, stable existing media sizes, and no horizontal overflow; four additional long-caption cases did not clip content.
