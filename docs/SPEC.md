# RiceFlow integrated management and marketplace specification

Planning revision · 18 December 2026 · Option C · BSIT capstone

RiceFlow supports independent rice traders through private seller workspaces and a shared buyer marketplace. Each seller controls its own business records. Buyers may compare published offers across approved stores, select a seller, and track their own orders. This document records the selected product direction, preserves useful prior requirements, and marks unapproved implementation behavior as a proposal.

## 1. Scope and assumptions

### Selected product scope

- Private web workspace for each seller's staff, products, suppliers, inventory, counter sales, orders, reports, and DSS.
- Shared marketplace for buyers to compare active stores' published offers, choose a seller, place an order, and view their own order history.
- Flutter/Dart buyer application using the platform API.
- One logical inventory ledger per seller. One physical location is proposed for the mock; multi-location support is not decided. Historical single-business stock movements used signed quantities: receipts and order-cancellation restorations were positive; sales were negative; adjustments could have either sign with a reason. Positive transaction inputs and signed ledger movements are distinct. The revised stock model remains unresolved.
- DSS recommendations are seller-specific and require a human decision before changing operational data.

### Planning assumptions

- Use synthetic data until authorized field data is available. Clearly identify simulated data in every screen, test, and thesis artifact.
- Currency is PHP and business dates use Asia/Manila. Timestamp storage format needs to be finalized with the implementation stack.
- Offers should be comparable by variety, known grade, price per kg, pack size, store, municipality, and availability. Price-per-kg comparison must use an exact, approved conversion/rounding rule.
- Manual seller review, one seller per checkout, pay on pickup, and confirmation-time stock holds are proposals pending the decisions in `DECISIONS.md`.

## 2. Actors and role matrix

| Actor | Scope and allowed work | Must be denied by default |
|---|---|---|
| Platform reviewer | Review seller applications and seller status only when explicitly granted the reviewer permission. | Private stock, supplier cost, sales, orders, reports, or DSS; reviewer permission does not replace seller membership. |
| Business owner | Manage an authorized business's staff, products, listings, stock, suppliers, sales, orders, reports, and DSS. | Any other business's private records. |
| Stock handler | Perform permitted receipts, counts, adjustments, and inventory views for assigned business. | Staff administration, platform review, or other business data. |
| Cashier | Make counter sales and handle the assigned business's pickup workflow if authorized. | Membership changes, private supplier costs unless granted, other businesses' ledgers, and unrelated orders. |
| Buyer | Browse public listings across active stores and read or cancel eligible orders they own. | Exact stock balances, costs, unpublished product data, staff actions, and another buyer's orders. |

These roles are a planning matrix. Membership roles, permission granularity, and platform-review authority require confirmation before RF-002 through RF-006.

## 3. Tenant boundaries and public data

A business is an independent trader and the tenant boundary for private operational data. Every private seller operation requires an authenticated user with active membership in that business and the appropriate role and permission. Buyer operations use separate authentication and ownership checks; buyers do not need seller membership to read their own orders. Platform review operations require explicit reviewer permission and remain limited to that scope. A client-supplied business identifier is context only; it never proves access. Switching active business must clear old page state and isolate API caches, notifications, background jobs, and exports.

The shared marketplace is a deliberately limited public surface. It returns only fields approved for publication, such as store name/municipality, variety, grade when known, price per kg, pack size, listing state, and a coarse availability indicator. It never returns exact private stock balances, purchase costs, supplier details, staff notes, sales, or DSS results. Only active sellers and published offers are selectable for a new order. Old orders remain visible to their buyer and selected seller under the final access policy.

### Architecture and access flow

```mermaid
flowchart TD
  Staff["Seller staff"] --> Membership{"Active membership and permission?"}
  Membership -->|Allowed| Private["Business-scoped services"]
  Membership -->|Denied| Deny["Deny request"]
  Private --> Store[("PostgreSQL business records")]
  Buyer["Flutter buyer"] --> Public["Published offer query"]
  Buyer --> Own{"Buyer owns order?"}
  Own -->|Yes| Order["Personal order view"]
  Own -->|No| Deny
  Public --> Select{"Active seller and listing?"}
  Select -->|Yes| Checkout["Validate selected seller and price"]
  Select -->|No| Deny
  Checkout --> Private
  Reviewer["Platform reviewer"] --> Review["Application and seller status only"]
  Review --> Store
```

A platform role does not grant access to seller workspaces. Business authorization must also cover direct API calls, nested resource references, scheduled tasks, cache keys, exports, and asynchronous work.

## 4. Seller onboarding and publication

The following sequence is a proposal for RF-004 and RF-005, not an already approved policy.

```mermaid
flowchart TD
  Apply["Seller application"] --> Review{"Authorized review"}
  Review -->|Rejected| Rejected["Record decision and reason"]
  Review -->|Approved| Activate["Activate business and owner membership"]
  Activate --> Publish["Owner publishes an offer"]
  Publish --> Public["Offer appears in marketplace"]
  Public --> Check{"Seller active and offer published?"}
  Check -->|No| Hidden["Hide and block new orders"]
  Check -->|Yes| Order["Allow buyer to select seller"]
```

Approval must be auditable and safe to retry. A seller cannot approve itself or directly grant itself platform privileges. Suspension behavior for open orders and held stock remains unresolved.

## 5. Buyer journey and order ownership

Proposed first marketplace journey:

1. Buyer searches by rice variety and municipality and compares published offers using common units.
2. Buyer selects one seller. The seller remains visible through product detail, cart, review, and order tracking.
3. The cart contains offers from one seller only. Adding an offer from another seller requires a clear keep-or-replace choice. The server rejects mixed-seller orders even if the client is bypassed.
4. At checkout, the server validates listing ownership, seller/listing state, quantity, current terms, and buyer identity. In the proposed pickup contract, `price_version` changes whenever listing price or pack weight changes; stale accepted terms require buyer reconfirmation. The server recomputes totals and, after successful version validation, stores immutable price and pack-size snapshots.
5. The seller sees only its own incoming order. The buyer can view only their own orders across stores. A buyer cannot infer another buyer's identity or history.
6. Fulfillment and payment follow the state model chosen before RF-013. Pay-on-pickup is the current proposal; the previous delivery and online payment flows remain a conflict to resolve.

### Proposed hold and stock flow

Confirmation-time hold is proposed and has not replaced the previous confirmation-time deduction rule yet.

```mermaid
flowchart TD
  Pending["Pending order: no hold"] --> Confirm{"Seller confirms and stock is available?"}
  Confirm -->|No| Decline["Decline with no stock effect"]
  Confirm -->|Yes| Hold["Create one hold transactionally"]
  Hold --> Outcome{"Terminal outcome"}
  Outcome -->|Cancel| Release["Release hold once"]
  Outcome -->|Paid collection| Collect["Deduct physical stock and release hold once"]
  Collect --> Sale["Write one completed sale"]
```

Counter sales consume only available stock and cannot consume held quantity. A retry must not duplicate a hold, sale, receipt, or money effect. Define expiry, missed pickup, returns, partial collection, and cancellation cutoffs before implementing the complete order flow.

## 6. Two-store acceptance scenario

This synthetic walkthrough is an acceptance target for the proposed hold model. Jasmine is ₱62/kg at store A and ₱65/kg at store B. Both use equivalent pack details. A begins with 250 kg and B with 150 kg. The buyer orders 50 kg from A for ₱3,100. Store B's inventory and sales remain private and unaffected.

| Event | A on hand | A held | A available | A sales |
|---|---:|---:|---:|---:|
| Opening stock | 250 kg | 0 kg | 250 kg | ₱0 |
| Submit 50 kg order | 250 kg | 0 kg | 250 kg | ₱0 |
| Confirm order | 250 kg | 50 kg | 200 kg | ₱0 |
| Sell 12 kg at counter for ₱744 | 238 kg | 50 kg | 188 kg | ₱744 |
| Paid collection of 50 kg order | 188 kg | 0 kg | 188 kg | ₱3,844 |
| Replay collection request | 188 kg | 0 kg | 188 kg | ₱3,844 |

In a fresh run, cancel after the 12 kg counter sale instead of collecting. A ends at 238 kg on hand, 0 kg held, 238 kg available, and ₱744 in sales. In both runs B remains at 150 kg and ₱0 in sales. Its DSS remains unchanged. A buyer sees only the buyer's own orders. A B manager may see A's published ₱62/kg offer as a marketplace buyer but cannot see A's private balances or reports.

## 7. Functional requirements retained for planning

Historical inventory semantics: transaction input quantities (including order and purchase-order lines) were positive magnitudes; `stock_movements.qty` was signed, with positive receipt/restoration, negative sale, and either-sign reasoned adjustment. The prior balance was the sum of signed movements and could not fall below zero. These historical semantics are retained for reconciliation and do not select the revised stock model, storage unit, or transaction precision.

These requirements remain in the scope unless a recorded decision changes them. Details marked as conflicts must be reconciled before dependent implementation.

- Identity: sign-in, sign-out/revocation, buyer identity, business memberships, server-side authorization, and platform review. Never let a client grant itself a role.
- Products and listings: seller-private product records, safe deactivation, independently published offer records, price and pack snapshots, and no leakage of private fields.
- Inventory: a ledger for receipts, counter sales, holds/releases if approved, and reasoned adjustments. Stock-changing transaction quantities must be positive. The current proposal uses whole-gram input, but this is not an approved universal precision. Physical and reserved balances are nonnegative, and reserved cannot exceed physical when holds are used. Changes must be atomic and auditable. Canonical units and transaction precision remain open decisions.
- Procurement: seller-owned suppliers and purchase orders, receipt posting through the inventory service, and duplicate receipt protection. The historical specification also required each purchase order to track `payment_status` as unpaid or paid to monitor payables. Retain that as a historical requirement pending RF-009 reconciliation; it is not approval of the revised payment workflow.
- Counter sales: cashier workflow, server-calculated totals, immutable line snapshots, stock safety, one receipt per operation, and retry protection.
- Marketplace orders: buyer-owned history, selected seller, listing and price validation, recorded status transitions, and cancellation rules chosen before RF-013.
- Reports and alerts: private per-business sales, stock, and purchasing views. Exports and background jobs enforce the same tenant boundary.
- DSS: per-business data only, explainable inputs and units, simulated-data labeling, missing-history behavior, and explicit human acceptance of changes.
- Historical requirements pending reconciliation (not optional in the prior specification and not approved for the revised contract): retail/wholesale tiers; web customer storefront; delivery addresses and fees; COD, GCash and bank transfer; payment proof uploads; notifications and printable receipts; dashboard metrics; ABC analysis; slow-moving flags; purchase-cost/margin alerts; and four-week weekly forecasting. Decide what is retained, replaced, or deferred before its dependent implementation task.

## 8. Data and security constraints

The approved storage representation and transaction precision for weights, quantities, prices, conversions, and rounding are unresolved. The current proposal uses positive whole-gram transaction input; that is not a universal requirement or approval of grams as the canonical database unit. Until storage and pricing are selected, examples must identify their proposed units and implementations must not mix decimal floating point with integer minor units. Store order and sale price/weight snapshots so later listing edits do not change history.

Use HTTPS for application and API traffic. Hash passwords with a secure password-hashing algorithm such as Argon2id or bcrypt, and rate-limit login attempts. Collect only necessary personal data. Use synthetic demo accounts and data. Protect credentials and payment artifacts. Paginate list APIs. Validate input at the API boundary. Authorize every private read and write on the server under the seller, buyer, or reviewer policy for that operation. Never commit secrets, real customer data, or unredacted private records.

## 9. API, database, DSS, and delivery references

- Proposed API resources and examples: [API.md](API.md).
- Tenant and service boundaries: [ARCHITECTURE.md](ARCHITECTURE.md).
- Schema proposal and tenant-safe relationship guidance: [DATABASE.md](DATABASE.md).
- Stock and order invariants: [BUSINESS_RULES.md](BUSINESS_RULES.md).
- Competing DSS methods and proposed calculations: [DSS.md](DSS.md).
- Mock evidence and unconfirmed point weights: [REQUIREMENTS.md](REQUIREMENTS.md).
- RF tasks and prerequisites: [ISSUES.md](ISSUES.md) and [ROADMAP.md](ROADMAP.md).

No database schema, API endpoint set, order status list, payment contract, or forecast formula is approved for implementation merely by appearing as a proposal in these documents. Record unresolved decisions in `DECISIONS.md` before the dependent task begins.
