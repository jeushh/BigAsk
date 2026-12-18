# Requirements and mock defense

Only mark work complete when a reviewer can repeat the workflow using persistent data. Record date, build, environment, scenario, expected and observed outcomes, evidence and reviewer. Confirm this proposed weighting with the adviser.

The eight architecture and business decision groups recorded as owner-approved in `DECISIONS.md` are current direction. Implementation remains gated on unresolved details listed there, including exact RLS policies and context handling, rounding/costing boundaries, order transition permissions, and DSS formulas/settings. Verify the approved behavior where details are sufficiently specified and verify the selected detailed policy after its remaining approval. Confirmed access requirements apply throughout: private seller operations require active membership, role and permission; buyer operations require ownership; reviewer operations require explicit reviewer permission, with no implied seller access.

|Capability|Proposed points|Tasks|Evidence|
|---|---:|---|---|
|Access and isolation|10|002, 003, 006, 016|Mandatory: authorized staff can read their own business ledger but a cashier in A cannot retrieve B’s ledger; a buyer cannot open another buyer’s order; and a platform reviewer without seller membership cannot inspect private seller data. If RF-015 exports exist in the reviewed build, verify cross-business export denial; otherwise mark export evidence pending RF-015.|
|Seller onboarding and publication|10|004–007|Demonstrate the approved activation and publication policy, including explicit reviewer permission if review actions are used. Hide one listing and verify public visibility updates.|
|Inventory|15|008, 013|Verify positive integer-gram transaction inputs, signed ledger direction, transactional reconciliation, nonnegative physical and reserved balances, and `reserved ≤ physical`. Verify immediate reservation on valid order submission, fulfillment deduction, cancellation release, protection of reserved stock from counter sales/transfers/damaged removals, idempotency, concurrency safety, and rollback.|
|Counter sales|10|010, 013|Verify one receipt per operation and correct stock; ensure direct sales cannot consume reserved stock.|
|Mobile marketplace|10|011–013|Compare public offers and support checkout across sellers by creating independent seller orders with all-or-nothing initial reservation. Track the approved lifecycle and enforce buyer ownership. Validate accepted terms server-side and recompute totals using exact arithmetic, integer grams, integer centavos, and approved rounding boundaries.|
|DSS|10|014|Use fulfilled sales for primary replenishment demand and preserve weekly order-demand reporting separately. Use approved SMA/WMA/SES candidates and chronological MAE selection. Explain quantities per tenant, branch, and stock item; flag zero, missing, and stockout data; and verify no cross-tenant influence.|
|Purchasing|10|009|Trace supplier purchase to actual receipt.|
|Advanced order handling|10|Follow-up after 013|Confirm exception cases with traders, including missed collection and changes after confirmation.|
|Reports and alerts|5|015|Reconcile exports and alerts within one business.|
|Final evaluation and refinement|10|After 018|Address field findings and measure revised workflows.|

The first six rows total 65 out of 100. RF-017 and RF-018 consolidate evidence for those rows without adding points. The working-system target is 60–70%. No completion percentage is being claimed.

Chapter 1 covers problems, goals and boundaries at participating stores. Chapter 2 compares related systems, marketplace design, inventory integrity and forecasting evidence. The methodology chapter explains participants, consent, system architecture, instruments, security checks, and forecast evaluation. Distinguish field observations from simulations.
