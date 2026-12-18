# Approved inventory, order, and financial rules

These business rules follow the owner-approved decisions in [DECISIONS.md](DECISIONS.md). They guide future implementation and do not claim that the behaviors exist in the current application.

## Inventory and quantities

- Maintain perpetual inventory with an auditable stock-movement ledger, transactional stock balances, and separate reservations by tenant, branch, and stock item. Store quantities as integer grams in PostgreSQL `BIGINT`.
- Available stock equals physical on-hand grams minus reserved grams. Stock balances cannot be negative. Reject sub-gram values rather than rounding them silently.
- Transaction inputs use positive quantity magnitudes. Ledger movements use signs to represent direction. Receipts increase physical stock; sales and fulfillment decrease it; adjustments may increase or decrease stock with a reason. Reservations change reserved balance, not physical on-hand stock.
- A valid submitted order reserves available stock immediately. Reject insufficient available stock. Shopping carts do not reserve.
- A supplier receipt increases physical stock only after verified receipt. Fulfillment reduces physical and reserved balances together. Cancellation releases a reservation once. Direct sales reduce available physical stock. Transfers and damaged-stock removals cannot use reserved stock.
- Use atomic transactions, suitable row locking, stable lock ordering, and idempotency for stock operations. Persist ledger entries, balances, and request identity consistently. Prevent overselling and duplicate stock effects. Correct posted entries through auditable reversals or adjustments.
- Store accepted package weights and selling terms on historical transactions. Support whole package counts for package sales and fractional kilograms for weight sales, subject to the one-gram storage precision and seller-defined minimum quantities.

## Orders and fulfillment

- Approved lifecycle names are Pending, Confirmed, Preparing, Ready for Fulfillment, Completed, and Cancelled. Rejection and expiration outcomes are also supported. Exact transitions, actor permissions, event/status representation, and delivery mapping remain open for RF-013.
- Pending reservation expiry is configurable, initially 24 hours. Confirmed orders remain reserved until fulfillment or authorized seller cancellation. Buyers may cancel pending orders. Cancellation after confirmation requires seller authorization. Completed orders require return or reversal workflows.
- Make confirmation, expiration, cancellation, and fulfillment concurrency-safe. A retry must not duplicate an order, reservation, payment, sale, refund, receipt, or stock deduction.
- Preserve scheduled pickup and future reservation requirements. A completed order recognizes the sale on fulfillment. Payment and fulfillment statuses are separate from order status.
- A multi-seller checkout yields independent seller orders with independent later fulfillment, payment, and cancellation lifecycles. Initial reservation across those orders succeeds entirely or has no reservation effects. The database/transaction boundary and retry/compensation behavior need detailed design.
- Revalidate that each offer is active, published, owned by the selected seller, and at the buyer-accepted version. Price or packaging changes increment the offer version and require reconfirmation. Recompute totals on the server and preserve accepted terms snapshots.

```mermaid
flowchart TD
  Cart["Cart: no reservation"] --> Submit{"Valid order and sufficient available stock?"}
  Submit -->|No| Reject["Reject without stock effect"]
  Submit -->|Yes| Reserve["Reserve stock transactionally at submission"]
  Reserve --> Pending["Pending, reservation expires after configured interval"]
  Pending --> Confirm["Confirmed"]
  Confirm --> Prepare["Preparing"]
  Prepare --> Ready["Ready for Fulfillment"]
  Ready --> Complete["Complete fulfillment, reduce physical and reserved stock"]
  Pending --> Cancel["Cancel or expire, release reservation"]
  Confirm --> Cancel
  Prepare --> Cancel
  Ready --> Cancel
  Complete --> Return["Return or reversal workflow"]
```

The diagram communicates approved lifecycle terms and reservation timing. It does not settle the allowed transition graph, rejection/expiry storage, or which roles may act at each step.

## Exact financial calculations

- Use PHP as the initial currency and integer centavos in PostgreSQL `BIGINT` for finalized amounts. Intermediate calculations use exact decimal arithmetic, never binary floating point.
- Use round-half-up at approved transaction boundaries. Order subtotals sum rounded line totals. The exact points where conversion, discount, and line-total rounding occur remain to be specified.
- Use moving weighted average for financial inventory costing, retaining enough internal precision and reconciling residuals. Physical stock rotation can follow FIFO independently.
- Preserve price, discount, package, and recognized COGS snapshots. Recognize sales at fulfilled marketplace orders or completed walk-in sales. Payments are tracked independently from revenue recognition.
- Posted financial entries are corrected through auditable reversals or adjustments. Tax, statutory accounting, and official invoice compliance are separate decisions.

## Payment, procurement, and returns

- Initial customer payment methods are COD, Cash on Pickup, manually verified GCash, manually verified Maya, and manually verified bank transfer. Payments go directly to independent sellers. RiceFlow does not hold or pool customer funds.
- Payment evidence is private. Authorized personnel verify actual receipt of funds. Keep order, payment, and fulfillment statuses separate and prevent duplicate payment records. Preserve auditable payment and refund history.
- Partial customer payments, automated gateways, cards, and platform-managed wallet are deferred.
- Procurement includes suppliers, authorized formal purchase orders, partial supplier deliveries, verified receipt posting, moving weighted average cost updates, accounts payable, partial supplier payments, and separately tracked supplier advances. Calculate payables from receipts under documented accounting boundaries.
- Supplier payments and stock receipt/procurement status are separate. Prevent duplicate receipts and payments. Customer refund and physical stock return are distinct operations.
- Delivery fees, proof retention/access details, invoice and receipt formats, notifications, and accounting edge cases require task-level decisions where not already set by the approved scope.

## Access and DSS

Apply tenant membership, role, and permission on every private seller operation, buyer ownership on buyer order operations, and explicit reviewer permission on platform review operations. PostgreSQL RLS is required as a second tenant boundary. Runtime roles must not bypass RLS, and tenant context must be safely propagated and cleared. See [ARCHITECTURE.md](ARCHITECTURE.md).

DSS methods, data populations, and recommendation behavior follow D-08 in [DECISIONS.md](DECISIONS.md) and [DSS.md](DSS.md). DSS remains seller-private, explainable, simulated until supported by evidence, and advisory only. No recommendation changes stock or creates a purchase order without a human action.
