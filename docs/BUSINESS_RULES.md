# Proposed inventory and order rules

Follow DECISIONS.md before implementation.

- Stock-changing request quantities are positive magnitudes; ledger movement quantities are signed to record direction (receipts/restorations positive, sales/deductions negative, and reasoned adjustments either sign). Do not confuse a positive input with a signed movement. Physical and reserved balances may be zero but cannot be negative; when holds apply, reserved ≤ physical and available = physical − reserved. Whole-gram input is part of the current proposal, not an approved universal precision. Storage units, transaction precision, and the stock model remain unresolved.
- Money must remain exact and must not use binary floating point. Price storage, price-per-kg conversion, line-total precision, and rounding remain unresolved in `DECISIONS.md`; do not apply a rounding rule before that decision.
- In the proposed pickup flow, snapshot the accepted pack weight and price only after server-side version validation, using the representation selected by the team. Pending requests have no reservation. An incoming purchase does not increase physical stock until receipt.
- Lock the relevant stock rows in product ID order within one transaction. Check availability after acquiring locks. Apply all order lines or none. Record a stable request ID, balance changes and ledger entries together.
- A counter sale consumes available stock and deducts physical stock immediately. A confirmed pickup deducts physical stock and releases its reserved quantity together, then creates one sale. A cancellation releases a reservation once. Disallow canceling a fulfilled order.
- Use Asia/Manila business days. Save timestamps with an offset. Keep adjustments traceable to a staff member and reason.

```mermaid
flowchart TD
  P["Pending request"] --> C{"Enough stock at confirmation?"}
  C -->|No| D["Decline with no hold"]
  C -->|Yes| H["Reserve once"]
  H --> A{"Outcome"}
  A -->|Canceled| R["Release hold"]
  A -->|Paid and collected| S["Deduct stock and release hold"]
  S --> F["Save sale in same transaction"]
```

## Marketplace checkout

- Show active, published offers. A customer can browse B while keeping a cart at A. Adding B’s offer requires an explicit choice to keep A’s cart or replace it. Reject mixed sellers on the server even if the UI is bypassed.
- Validate that every listing belongs to the selected seller. Check publication, seller status, version, quantities and current terms. In the proposed pickup flow, `price_version` changes whenever listing price or pack weight changes. Validate the submitted version before order creation; stale terms return HTTP 409 with updated terms and require buyer reconfirmation. After successful validation, snapshot the accepted price and pack weight for later fulfillment.
- Keep buyer ownership and seller ownership on the same order. Record each transition, actor and time. Allow pending → confirmed, declined or canceled. Allow confirmed → fulfilled or canceled. A pending cancellation has no stock effect. All three terminal states block new transitions.
- The earlier GitHub approach deducts stock at confirmation. Under this proposed hold model, confirmation changes reserved stock only. A single operation may never apply both approaches.
- A suspended seller cannot accept new marketplace orders. Preserve historical orders and escalate unfulfilled holds under the policy agreed during onboarding. No automatic transfer to another seller.

