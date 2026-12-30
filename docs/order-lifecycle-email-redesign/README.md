# NextPlay — order lifecycle emails (NPS-EMAIL-02)
**Baseline:** supplied Archive 3.zip, inspected 30 Dec 2026. **Target:** Codex implementation brief, not an application patch. Root AGENTS.md is authoritative; CLAUDE.md is the companion. This replaces the previous active three-customer-email brief; retain that older directory as historical context.

## Scope and recipient matrix
**Latest user clarification overrides all earlier customer-redesign instructions:** all four designs are exclusively for order team and authorized forwarding recipients. Do not edit, re-route, rebrand, suppress, or add customer-facing emails. The first two references already show internal emails; the artwork and shipment examples display Customer in preview chrome and customer-oriented copy, but their layout is the visual reference for staff/forwarding only.

| Lifecycle | Order team | Authorized configured forwarding | Customer |
|---|---|---|---|
| Order placed | 01 — existing internal event | 01 — existing manual and automatic order forward | Unchanged |
| Verified full payment | 02 — add internal event | 02 — settlement forward | Unchanged |
| Artwork ready for approval | 03 — add internal proof-ready event | 03 — proof-ready forward | Unchanged |
| Shipment dispatched | 04 — add internal first-dispatch event | 04 — shipment-dispatch forward | Unchanged |

Keep all four reference files byte-identical. Staff/forwarding versions share the same body design, with separate envelope, authorization and delivery identities. Do not automatically forward an already sent customer MIME message; build from authorized persisted data. Existing quote/contact forwarding remains unchanged. Manual order forward continues to use 01; any new manual event-specific selector is out of scope unless approved.

**Copy and CTA decision gate:** the last two screenshots use customer-specific second-person copy, customer approval/receipt actions and customer footer. Preserve their exact layout, section placement, visual styling and every content slot. To avoid misleading staff or links that they cannot access, use the staff-safe draft wording in 04/05 only after owner approval; until then retain screenshot as acceptance target and flag wording/destinations as unresolved. The original screenshots/prototype must not be edited. No new customer account receipt/rating feature is authorized. Do not send internal notices to customers.

## Read in order
1. [Design system](01-DESIGN-SYSTEM.md)
2. [Order placed](02-ORDER-PLACED.md)
3. [Payment received](03-PAYMENT-RECEIVED.md)
4. [Artwork approval](04-ARTWORK-APPROVAL.md)
5. [Shipment dispatched](05-SHIPMENT-DISPATCHED.md)
6. [Repository integration and data contract](06-INTEGRATION-DATA-CONTRACT.md)
7. [Forwarding and security](07-FORWARDING-SECURITY.md)
8. [Implementation and QA](08-IMPLEMENTATION-QA.md)
9. [Codex execution prompt](09-CODEX-EXECUTION-PROMPT.md)
10. [Acceptance checklist](10-ACCEPTANCE-CHECKLIST.md)

## Reference
[Offline exact-image prototype gallery](prototype-reference.html) — original screenshot bytes, no redesigned UI. [Original prototype URL](ORIGINAL-PROTOTYPE-URL.md) — no live URL supplied. Reference hashes in SHA256SUMS; verify before implementation. The email client To/Subject/Attachments chrome is not email HTML.
