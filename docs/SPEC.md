# RiceFlow integrated management and marketplace specification

Planning revision · 18 December 2026 · Option C · BSIT capstone

RiceFlow supports independent rice traders through private seller workspaces and a shared buyer marketplace. Each seller controls its own tenant and branch records. Buyers may compare published offers across active stores, submit a multi-seller cart that creates independent seller orders, and track only their own orders. This document records the owner-approved direction, preserves historical requirements, and marks remaining implementation details for decision.

## 1. Scope and assumptions

### Selected product scope

- Private web workspace for each seller's staff, products, suppliers, inventory, counter sales, orders, reports, and DSS.
- Shared marketplace for buyers to compare active stores' published offers and check out across multiple sellers. Create an independent order for each seller, reserve all initial stock atomically across the checkout, and let buyers view their own order history.
- Flutter/Dart buyer application using a versioned REST API.
- Shared PostgreSQL database and schema with business tenants and multiple branches. Inventory is a perpetual, auditable ledger with transactional balances and separate reservations, tracked per tenant, branch, and stock item. Historical signed movement semantics remain useful: positive receipts/restorations, negative sales/deductions, reasoned adjustments of either sign. Positive transaction inputs and signed ledger movements are distinct.
- Canonical quantities are integer grams in PostgreSQL `BIGINT`. Final monetary values are integer centavos in PostgreSQL `BIGINT`; intermediate financial calculations use exact decimal arithmetic.
- DSS recommendations are seller-specific and require a human decision before changing operational data.

### Planning assumptions

- Use synthetic data until authorized field data is available. Clearly identify simulated data in every screen, test, and thesis artifact.
- Initial currency is Philippine Peso and business dates use Asia/Manila. Timestamp/database representation and time-zone handling remain implementation details.
- Offers should be comparable by variety, known grade, price per kg, package size, store, municipality, and coarse availability. Use exact decimal arithmetic and the approved half-up rounding rule, while specifying exact conversion and transaction boundaries before implementation.
- Review workflow details, public wholesale visibility, delivery mapping, payment-proof retention, and final seller activation policy remain subject to the open decisions in `DECISIONS.md`.

## 2. Actors and role matrix

| Actor | Scope and allowed work | Must be denied by default |
|---|---|---|
| Platform reviewer | Review seller applications and seller status only when explicitly granted the reviewer permission. | Private stock, supplier cost, sales, orders, reports, or DSS; reviewer permission does not replace seller membership. |
| Business owner | Manage an authorized business's staff, products, listings, stock, suppliers, sales, orders, reports, and DSS. | Any other business's private records. |
| Stock handler | Perform permitted receipts, counts, adjustments, and inventory views for assigned business. | Staff administration, platform review, or other business data. |
| Cashier | Make counter sales and handle the assigned business's pickup workflow if authorized. | Membership changes, private supplier costs unless granted, other businesses' ledgers, and unrelated orders. |
| Buyer | Browse public listings across active stores and read or cancel eligible orders they own. | Exact stock balances, costs, unpublished product data, staff actions, and another buyer's orders. |

Roles and permissions are tenant-specific except platform reviewer permissions. The complete role/permission catalog and reviewer permission administration remain to be specified before RF-002 through RF-006.

## 3. Tenant boundaries and public data

A business is an independent trader and tenant boundary for private operational data, with one or more branches. Every private seller operation requires authenticated identity, active tenant membership, and the operation's role and permission. Enforce tenant scope through Laravel Policies and PostgreSQL RLS. Application database roles cannot bypass RLS. Exact policies, safe roles, transaction-local tenant context, pooled-connection reuse, and background-job context need a design before implementation. Buyer operations use separate ownership checks; buyers do not need seller membership to read their own orders. Platform review requires explicit permission and is limited to the assigned review scope. A client-supplied tenant identifier is context only and never grants access. Switching tenant clears old state and isolates API caches, notifications, background jobs, and exports.

The shared marketplace is a deliberately limited public surface. It returns only fields approved for publication, such as store name/municipality, variety, grade when known, price per kg, package size, listing state, and coarse availability. It never returns exact private stock balances, purchase costs, supplier details, staff notes, payments, sales, or DSS results. Only active sellers and published offers are selectable for a new order. Old orders remain visible to their buyer and selected seller under their respective ownership and tenant policies.

### Architecture and access flow

```mermaid
flowchart TD
  Staff["Seller staff"] --> Membership{"Active tenant membership and permission?"}
  Membership -->|Allowed| Private["Business-scoped services"]
  Membership -->|Denied| Deny["Deny request"]
  Private --> RLS{"PostgreSQL RLS with transaction-local tenant context"}
  RLS --> Store[("Shared PostgreSQL schema")]
  RLS -->|Missing or invalid context| Deny
  Buyer["Flutter buyer"] --> Public["Published offer query"]
  Buyer --> Own{"Buyer owns order?"}
  Own -->|Yes| Order["Personal order view"]
  Own -->|No| Deny
  Public --> Select{"Active seller and published listing?"}
  Select -->|Yes| Checkout["Validate each seller's offers and price terms"]
  Select -->|No| Deny
  Checkout --> Private
  Reviewer["Platform reviewer"] --> Review{"Explicit reviewer permission?"}
  Review -->|Allowed, assigned scope only| Store
  Review -->|Denied| Deny
```

A platform role does not grant access to seller workspaces. Business authorization must also cover direct API calls, nested resource references, scheduled tasks, cache keys, exports, and asynchronous work.

## 4. Seller onboarding and publication

The exact registration and activation workflow, including whether applications require manual review, remains open. Any review operation requires explicit reviewer permission and must not expose seller-private data. The following sequence is illustrative only.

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

Any activation or review decision must be auditable and safe to retry. A seller cannot grant itself platform privileges. Suspension behavior for open orders, reservations, and payments remains unresolved.

## 5. Buyer journey and order ownership

Approved marketplace journey:

1. Buyer searches by rice variety and municipality and compares published offers using common units.
2. Buyers may compare and place orders with multiple sellers in one checkout. The checkout produces a separate seller order for each selected seller, with independent later fulfillment, payment, and cancellation lifecycles.
3. The server rejects unavailable or invalid offers and reserves each seller order's stock at successful submission. Initial reservation across all seller orders is all-or-nothing. Shopping carts themselves reserve nothing.
4. At checkout, the server validates listing ownership, seller/listing state, quantity, current terms, and buyer identity. `price_version` changes whenever price or package weight changes; stale accepted terms require buyer reconfirmation. The server recomputes totals and stores immutable price, discount, packaging, and accepted-term snapshots.
5. The seller sees only its own incoming order. The buyer can view only their own orders across stores. A buyer cannot infer another buyer's identity or history.
6. Approved lifecycle labels are Pending, Confirmed, Preparing, Ready for Fulfillment, Completed, and Cancelled, with rejection and expiration outcomes. Exact transitions and actor permissions remain to be defined before RF-013. Pending reservations expire after a configurable period, initially 24 hours. Confirmed orders remain reserved until fulfillment or authorized seller cancellation. Buyers may cancel pending orders; after confirmation, seller authorization is required. Completed orders use return or reversal workflows.
7. Initial customer payments include COD, Cash on Pickup, and manual GCash, Maya, or bank-transfer verification. Payments go directly to sellers. RiceFlow does not hold customer funds. Order, payment, and fulfillment statuses are separate. See [DECISIONS.md](DECISIONS.md) for deferred payment features and procurement scope.

### Approved reservation and stock flow

Reservations begin on successful order submission, not at confirmation. Physical stock remains unchanged until fulfillment.

```mermaid
flowchart TD
  Cart["Shopping cart: no reservation"] --> Submit{"Valid order and stock available?"}
  Submit -->|No| Reject["Reject without stock effect"]
  Submit -->|Yes| Pending["Reserve at submission; Pending"]
  Pending --> Confirm["Confirmed"]
  Confirm --> Preparing["Preparing"]
  Preparing --> Ready["Ready for Fulfillment"]
  Pending -->|Cancel or expire| Release["Release reservation"]
  Confirm -->|Authorized cancellation| Release
  Preparing -->|Authorized cancellation| Release
  Ready -->|Authorized cancellation| Release
  Ready -->|Fulfill| Collect["Reduce physical and reserved stock"]
  Collect --> Sale["Write one completed sale"]
```

Counter sales consume only available stock and cannot consume reserved quantity. A retry must not duplicate an order, reservation, sale, payment, receipt, refund, or money effect. Confirmation and expiration races must be safe. The transition graph, rejection/expiration representation, delivery mapping, partial fulfillment, and cancellation permissions need precise design before order implementation.

## 6. Two-store acceptance scenario

This synthetic walkthrough is an acceptance target for the approved reservation model. Jasmine is ₱62/kg at store A and ₱65/kg at store B. Both use equivalent pack details. A begins with 250 kg and B with 150 kg. The buyer orders 50 kg from A for ₱3,100. Store B's inventory and sales remain private and unaffected.

| Event | A on hand | A held | A available | A sales |
|---|---:|---:|---:|---:|
| Opening stock | 250 kg | 0 kg | 250 kg | ₱0 |
| Submit valid 50 kg order | 250 kg | 50 kg | 200 kg | ₱0 |
| Confirm order | 250 kg | 50 kg | 200 kg | ₱0 |
| Sell 12 kg at counter for ₱744 | 238 kg | 50 kg | 188 kg | ₱744 |
| Paid collection of 50 kg order | 188 kg | 0 kg | 188 kg | ₱3,844 |
| Replay collection request | 188 kg | 0 kg | 188 kg | ₱3,844 |

In a fresh run, cancel after the 12 kg counter sale instead of collecting. A ends at 238 kg on hand, 0 kg held, 238 kg available, and ₱744 in sales. In both runs B remains at 150 kg and ₱0 in sales. Its DSS remains unchanged. A buyer sees only the buyer's own orders. A B manager may see A's published ₱62/kg offer as a marketplace buyer but cannot see A's private balances or reports.

## 7. Functional requirements retained for planning

Historical inventory semantics: transaction inputs are positive magnitudes; ledger movement quantities are signed, with positive receipt/restoration, negative sale/deduction, and either-sign reasoned adjustment. The approved model below uses grams, separate reservations, and transactional balances.

- Identity: sign-in, sign-out/revocation, buyer identity, business memberships, server-side authorization, and platform review. Never let a client grant itself a role.
- Products and listings: seller-private product records, safe deactivation, independently published offer records, price and pack snapshots, and no leakage of private fields.
- Inventory: perpetual auditable ledger, transactional balances, and separate reservations by tenant, branch, and stock item. Store integer grams in `BIGINT`, with one-gram precision. Reservations do not reduce physical stock. Fulfillment reduces physical and reserved balances; cancellation releases reservations. Transfers and damaged-stock removals cannot consume reserved stock. Prevent negative balances and overselling, and make changes atomic, idempotent, and auditable.
- Procurement: seller-owned suppliers and formally approved purchase orders, partial supplier deliveries, verified receipt posting through the inventory service, duplicate receipt protection, weighted-average cost updates, accounts payable, partial supplier payments, and separately tracked advances. Keep supplier payment separate from procurement/receipt status. Preserve historical payable requirements while mapping them to the receipt-based calculation boundary approved for RF-009.
- Counter sales: cashier workflow, server-calculated totals, immutable line snapshots, stock safety, one receipt per operation, and retry protection.
- Marketplace orders: buyer-owned history, independent seller orders, all-or-nothing initial reservation across a multi-seller checkout, listing and version validation, exact server-side totals, and recorded status transitions. Use approved lifecycle names and cancellation/expiry rules, while resolving exact transitions and permissions before RF-013.
- Reports and alerts: private per-business sales, stock, and purchasing views. Exports and background jobs enforce the same tenant boundary.
- DSS: private per tenant, branch, and stock item. Replenishment demand uses actual fulfilled sales. Candidate methods are SMA, WMA, and SES with alpha 0.1–0.9 by 0.1. Select by comparable time-ordered MAE without future-data leakage. Support daily and weekly forecasts, explainable advice, simulated/insufficient-data labels, and human action before changes. Preserve weekly order-demand reporting separately.
- Preserved historical requirements with implementation mapping still needed: retail/wholesale tiers and eligibility; web customer storefront needs relative to the Flutter marketplace; delivery addresses and fees; payment evidence and retention; notifications and printable receipts; dashboard metrics; ABC and margin analysis. D-07 now defines initial customer payment scope, private proofs and refund tracking, with partial payments/gateways/cards/wallet deferred. D-08 defines slow moving as positive stock with no sales in the previous 30 days. See [DECISIONS.md](DECISIONS.md) for remaining task gates.

## 8. Data and security constraints

Store quantities as integer grams and finalized monetary amounts as integer centavos in PostgreSQL `BIGINT`. Use exact decimal arithmetic for intermediate calculations, never binary floating point. Apply round-half-up at defined transaction boundaries. Sum rounded line totals for order subtotals. Exact boundaries, internal costing precision and residual reconciliation remain to be specified. Use moving weighted-average financial costing; physical rotation may follow FIFO. Store accepted price, discount, package, and COGS snapshots so later listing edits do not change history. Reject sub-gram quantities without rounding. Package sales use whole packages; weight sales may use fractional kilograms within the one-gram precision.

Use HTTPS for application and API traffic. Hash passwords with secure password hashing and rate-limit login attempts. Collect only necessary personal data. Use synthetic demo accounts and data. Protect credentials and private payment proofs. Paginate list APIs. Validate input at the API boundary. Authorize every seller operation through Laravel Policy checks and PostgreSQL RLS using safe non-bypass runtime roles. Define transaction-local tenant context, pooled-connection cleanup/reuse, and background-job context before implementation. Buyer operations require ownership; platform review requires explicit reviewer permission and does not grant seller access. Never commit secrets, real customer data, or unredacted private records.

## 9. API, database, DSS, and delivery references

- Approved API direction and illustrative resources/examples: [API.md](API.md).
- Tenant and service boundaries: [ARCHITECTURE.md](ARCHITECTURE.md).
- Schema proposal and tenant-safe relationship guidance: [DATABASE.md](DATABASE.md).
- Stock and order invariants: [BUSINESS_RULES.md](BUSINESS_RULES.md).
- Approved DSS method families, historical traceability, and open calculation details: [DSS.md](DSS.md).
- Mock evidence and unconfirmed point weights: [REQUIREMENTS.md](REQUIREMENTS.md).
- RF tasks and prerequisites: [ISSUES.md](ISSUES.md) and [ROADMAP.md](ROADMAP.md).

The technology and business decisions in [DECISIONS.md](DECISIONS.md) are approved. The exact schema, RLS policies, API endpoint contract, order transition graph, rounding/costing details, and DSS formula settings remain implementation gates. Record further decisions there before dependent tasks begin.
