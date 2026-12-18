# Proposed inventory and order rules

Follow DECISIONS.md before implementation.

- Use kg in screens, positive whole grams internally and integer centavos per kg. Snapshot sack weight and price at transaction time. Round each line once to the nearest centavo, half up. Confirm independent wholesale prices with the client.
- Available = physical stock less confirmed holds. Pending requests have no hold. An incoming purchase does not increase physical stock until receipt.
- Lock the relevant stock rows in product ID order within one transaction. Check availability after acquiring locks. Apply all order lines or none. Record a stable request ID, balance changes and ledger entries together.
- A counter sale deducts physical stock immediately. A confirmed pickup deducts physical and reserved quantities together and creates one sale. A cancellation releases a hold once. Disallow canceling a fulfilled order.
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
- Validate that every listing belongs to the selected seller. Check publication, seller status, version, quantities and current price. If the price changed, show updated terms and ask the buyer to confirm again before submitting. Record the accepted price and pack size for later fulfillment.
- Keep buyer ownership and seller ownership on the same order. Record each transition, actor and time. Allow pending → confirmed, declined or canceled. Allow confirmed → fulfilled or canceled. A pending cancellation has no stock effect. All three terminal states block new transitions.
- The earlier GitHub approach deducts stock at confirmation. Under this proposed hold model, confirmation changes reserved stock only. A single operation may never apply both approaches.
- A suspended seller cannot accept new marketplace orders. Preserve historical orders and escalate unfulfilled holds under the policy agreed during onboarding. No automatic transfer to another seller.
