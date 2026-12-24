# RiceFlow decision record

This record distinguishes approved owner decisions from unresolved implementation details and historical requirements. RF-000R aligned the planning baseline. The project owner explicitly approved the eight decision groups below on 18 December 2026. These decisions direct future implementation but do not claim that every rule is implemented.

## Approved by the project owner — 18 December 2026

### D-02 implementation clarification — canonical business key

The owner-approved RF-002-B/C/D implementation clarification selects `business_id` as the canonical database tenant identifier. Existing memberships, products, suppliers, stock movements, inventory services, and composite foreign keys use `business_id`. Preserve those identities and relationships. Do not add a parallel `tenant_id` column. One independent business is one tenant, branches belong to their parent business, and users may hold separately authorized memberships in multiple businesses. This clarification only resolves the identifier naming conflict in D-02 and does not waive the approved membership, authorization, RLS, or isolation requirements.

RLS implementation boundary identified during RF-002-B/C/D-R1: PostgreSQL custom settings set by a shared application connection are mutable by that connection and cannot independently prove the authenticated actor or active membership. Policies that trust only a caller-set `business_id` or `user_id` would therefore be unsafe. RF-002-R3 has authored source for versioned HMAC-SHA-256 context bound to actor, scope, business, backend PID, transaction ID, issue/expiry times, nonce, key ID, and database audience. A transaction-local setting carries the token, and protected PostgreSQL functions verify it and current membership. Actor-only discovery and seller-bound contexts are separate. Runtime credentials cannot read the verification table or directly read token rows. The application token signer uses dedicated configuration, not `APP_KEY`. The personal access token table remains owned by the environment migration role and has RLS enabled without FORCE. The exact-hash verifier is owned by the environment-specific non-login helper role and receives a verifier-only SELECT policy. Application roles have no direct token SELECT. Source readiness does not establish runtime enforcement. Local test PostgreSQL provisioning and restricted-role verification passed on 2026-12-24 (see RF-002 verification evidence below). Fresh hosted CI and development/deployment provisioning remain pending. Future public marketplace access requires a separately constrained published-field surface.

### D-01 — Technology stack

- Backend: PHP with Laravel. Database: PostgreSQL.
- Web integration: Inertia.js with React and TypeScript.
- Web styling and components: Tailwind CSS and shadcn/ui.
- Mobile application: Flutter and Dart.
- Authentication: Laravel Sanctum. API: versioned REST.
- Architecture: multi-tenant modular monolith. Supabase is excluded. Do not introduce microservices without explicit approval.

### D-02 — Multi-tenant architecture and access

- Use one shared PostgreSQL database and schema. Each independent rice business is a tenant, and each tenant may have multiple branches. Users may belong to multiple tenants.
- Membership, roles, and permissions are tenant-specific. Identify tenant-owned records by `tenant_id`, with tenant-aware foreign keys and database constraints.
- Enforce access in Laravel Policies and PostgreSQL Row-Level Security (RLS), with cross-tenant isolation tests and audit logs. Application database roles must not bypass RLS.
- Design must specify safe RLS roles, transaction-local tenant context, connection-pool/reuse behavior, background jobs, and authorized marketplace operations before implementation.
- Customer accounts are platform-level and separate from tenant memberships. Buyer operations require buyer ownership checks. Public listings expose approved fields only. Administrative and reviewer access requires explicit permission. No implicit cross-tenant access.

### D-03 — Inventory management

- Use perpetual inventory with an auditable stock-movement ledger, transactional stock balances, and separate reservations.
- Track inventory by tenant, branch, and stock item. Available stock is on-hand stock less reserved stock. Prevent negative balances and overselling.
- Use atomic transactions, suitable locking, and idempotency. Correct posted transactions through reversals or adjustments.
- Supplier receipts increase physical stock. Reservations do not reduce physical stock. Fulfillment reduces physical and reserved stock. Cancellation releases reservations. Direct sales reduce available physical stock.
- Transfers and damaged-stock removals must not consume reserved stock.

### D-04 — Quantity and unit precision

- Canonical stored quantity is integer grams in PostgreSQL `BIGINT`, with one gram as minimum supported precision. Reject unsupported sub-gram values without silent rounding.
- Display kilograms and configurable packaging units. Support retail and wholesale transactions, seller-defined package weights and minimum selling quantities, whole package counts for package sales, and fractional kilograms for weight sales.
- Transaction quantities are positive and stock balances are nonnegative. Preserve the historical package weight and accepted selling terms on transactions.
- A price or package-weight change creates an updated offer version and requires stale-offer reconfirmation. Retail and wholesale offers may draw from the same stock item.

### D-05 — Financial calculations

- Initial currency is Philippine Peso. Finalized monetary amounts use integer centavos in PostgreSQL `BIGINT`. Intermediate calculations use exact decimal arithmetic, never binary floating point.
- Apply round-half-up at explicitly defined transaction boundaries. Order subtotals sum rounded line totals.
- Use moving weighted average inventory costing. Retain adequate internal costing precision and reconcile rounding residuals.
- Preserve historical snapshots of price, discount, packaging, and recognized cost of goods sold (COGS). Recognize sales on fulfillment or a completed walk-in sale. Track payments independently from revenue recognition.
- Posted financial transactions are corrected by auditable reversals or adjustments. Calculations are authoritative on the server, and tenant financial records are independent. Physical stock rotation may use FIFO independently of financial costing.
- Tax treatment, statutory accounting, and official invoicing compliance are separate, unresolved decisions.

### D-06 — Orders, reservations, and cancellation

- Shopping carts do not reserve stock. A valid submitted order immediately reserves stock. Reject insufficient available inventory.
- Approved lifecycle names are Pending, Confirmed, Preparing, Ready for Fulfillment, Completed, and Cancelled. Rejection and expiration outcomes are supported. The detailed transition graph and actor permissions remain to be approved.
- Pending-order reservation expiry is configurable and initially 24 hours. Confirmed orders remain reserved until fulfillment or authorized cancellation.
- Buyers may cancel pending orders. Cancellation after confirmation requires authorized seller approval. Completed orders use return or reversal workflows.
- Expiration and confirmation must be concurrency-safe. Prevent duplicate orders, reservations, and stock deductions. Preserve stale-price and package reconfirmation.
- Multi-seller checkout creates independent seller orders. Initial reservation across these orders is all-or-nothing. Seller orders have independent fulfillment, payment, and cancellation lifecycles.
- Preserve scheduled pickup and future reservation requirements.

### D-07 — Payment and procurement

Initial customer payment scope:

- Cash on Delivery and Cash on Pickup.
- Manual GCash, Maya, and bank-transfer verification.
- Refund tracking. Payments go directly to independent sellers; RiceFlow does not hold or pool customer funds.
- Payment proofs are private. Authorized personnel verify actual receipt of funds.
- Order, payment, and fulfillment statuses are separate. Prevent duplicate payment records and retain auditable payment/refund history.

Deferred customer payment features:

- Partial customer payments, automated payment gateways, credit-card integration, and a platform-managed digital wallet.

Procurement scope:

- Supplier management, formal purchase orders with authorized approval, partial supplier deliveries, and inventory updates only on verified stock receipt.
- Update moving weighted average cost on receipt. Support accounts payable, partial supplier payments, and separately tracked supplier advances.
- Calculate payables from receipts subject to documented accounting boundaries. Prevent duplicate receipts and supplier payments. Supplier-payment status is independent of procurement and inventory-receipt status.
- Customer refunds and physical stock returns are separate operations.

### D-08 — Decision Support System

- Use statistical demand forecasting and rule-based recommendations. Approved candidates are Simple Moving Average, Weighted Moving Average, and Simple Exponential Smoothing (SES). Test SES alpha values 0.1 through 0.9 in increments of 0.1.
- Select a model automatically using comparable historical mean absolute error (MAE) with time-ordered validation and no future-data leakage. Provide daily and weekly forecasts.
- Actual fulfilled sales are the primary replenishment demand history. Preserve historical weekly order-demand reporting as a separate metric.
- Forecast independently by tenant, branch, and stock item. Distinguish zero demand, missing data, and stockout periods. Require sufficient history for model selection. Label simulated-data and insufficient-data forecasts clearly.
- Allow scheduled and authorized on-demand forecast generation. Preserve forecast history, model parameters, and accuracy measurements.
- Base reorder points on forecast demand, lead time, and safety stock. Account for reservation timing and eligible incoming deliveries without counting demand twice.
- Provide low-stock alerts, stockout risk, overstock detection, and suggested purchase quantities. Slow-moving inventory means positive stock with no sales during the previous 30 days.
- Recommendations must be explainable and must not create purchase orders or modify inventory without a human action.
- External AI services, advanced machine learning, ARIMA, and seasonal models are deferred.

## Reconciled historical requirements and conflicts

The earlier single-business specification and Phase 0 drafts are historical sources, not current authority where they conflict with D-01 through D-08. Preserve their traceability and requirements that remain in scope. Do not silently remove mandatory procurement, payment, reporting, delivery/pickup, wholesale, security, or forecasting requirements. Resolve any item not covered by the approved decisions at its dependent task.

- Earlier stack material named NestJS/TypeScript/TypeORM, React, and Expo. D-01 selects Laravel, Inertia, React/TypeScript, and Flutter/Dart. The prior requirement for HTTPS, secure password hashing, and login rate limiting remains.
- Earlier inventory behavior deducted physical stock at order confirmation, used whole-package quantities, and had no separate submitted-order reservation. D-03 and D-06 replace the conflicting stock timing and quantity direction. Historical signed movement semantics remain useful: positive receipt/restoration, negative sale/deduction, reasoned adjustments of either sign.
- Earlier money used `DECIMAL(10,2)` and order-line prices; D-04 and D-05 select grams and integer centavos for finalized storage. Their API representation, intermediate formulas, and rounding boundaries still need precise contracts.
- The previous order states included `awaiting_stock`, `pending`, `confirmed`, `preparing`, `ready_for_pickup`, `out_for_delivery`, `completed`, and `cancelled`, with `placed` as an event. D-06 approves the new lifecycle labels and submitted-order reservation. Preserve delivery and awaiting-stock behavior as historical requirements for explicit mapping. Determine transitions, rejection/expiry representation, delivery status mapping, and permissions before RF-013.
- The prior checkout included delivery or pickup, a configurable delivery fee, COD, GCash, and bank transfer with private proof uploads. D-07 defines current payment methods and private proof handling. Delivery fees, proof retention/access details, receipt/invoice behavior, notification scope, and mapping of legacy workflows need decisions before affected implementation. Keep scheduled pickup in scope.
- Prior price tiers showed wholesale prices only for administrator-approved retailers. D-04 confirms retail and wholesale transactions but does not settle marketplace visibility, buyer eligibility, approval authority, or wholesale offer display. Resolve those before RF-007.
- Prior weekly DSS requirements used eight weeks of order demand, four-week forecasts, Holt's trend, WAPE, reorder calculations, ABC analytics, and margin alerts. D-08 selects SMA, WMA, and SES with MAE model selection and separates fulfilled-sales replenishment demand from weekly order-demand reporting. Preserve historical measures and analytics pending a detailed RF-014/RF-015 mapping. Do not merge their measures or data populations.
- The former prototype's one-seller checkout and confirmation-time hold were proposals. D-06 now approves independent seller orders and all-or-nothing initial reservation across a multi-seller checkout. Define transaction scope and recovery semantics for this atomic operation before implementation.
- `docs/ISSUES.md` is preserved as the historical task sheet. Its RF-000R prompt, two-store test, and RF-013 acceptance text still require one-seller checkout, mixed-cart rejection, and no reservation while an order is pending. These statements conflict with D-06 and are not current implementation acceptance criteria. Update the task sheet only under a separately authorized task; until then, follow D-06 and this reconciled documentation.

## Existing implementation observations

These are limited observations from files inspected for this documentation task, not a full code review or test result. Do not treat existing implementation behavior as an exception to D-01 through D-08.

- `backend/database/migrations/2026_12_16_000001_create_riceflow_tables.php` stores gram and centavo integers and physical/reserved balances, but uses `business_id`, has no branch records or RLS policies, and defines owner/staff/customer roles. Tenant identifiers, branch support, reviewer/buyer separation, tenant-specific permissions, RLS roles/policies, and context handling still need reconciliation before relying on this schema.
- `backend/app/Services/InventoryService.php` and `backend/app/Http/Controllers/InventoryController.php` implement receipt and whole-sack direct sale paths. The inspected routes do not show order submission, multi-seller checkout, reservation-on-submission, fulfillment, cancellation, transfers, or damaged-stock workflows. Existing inventory code is partial relative to D-03, D-04, and D-06.
- `backend/app/Services/RestockingBaseline.php` implements a seven-day heuristic with supplied safety and confirmed-demand inputs. The inspected service does not implement the approved SMA/WMA/SES candidate selection or time-ordered MAE validation, daily-and-weekly forecast history, or the full D-08 requirement set.
- The repository has Laravel, Flutter, migration, and CI files, so the former planning-only baseline no longer describes this checkout. File presence alone does not establish RF-001 completion. The documentation task did not run application tests or builds.

## Remaining decisions and technical details

| Needed before | Open detail |
|---|---|
| RF-001 / RF-002 | Fresh hosted CI and development/deployment verification of RLS, helper ownership, signing material and grants; deployment key rotation and credential handling. Local test verification passed on 2026-12-24. Branch-level inventory allocation remains an RF-008 dependency. |
| RF-004–006 | Reviewer permission assignment; seller suspension effects on open orders, reservations, payments, and branches; membership role/permission catalog and last-owner protection. |
| RF-007 | Public marketplace fields and coarse availability; wholesale eligibility and visibility; seller package/minimum-quantity configuration and offer version contract. |
| RF-008–010 | Stock-balance and ledger schema; reservation representation; transaction/idempotency boundaries; transfer and damaged-stock workflow; exact WMA costing precision and residual reconciliation. |
| RF-011–013 | Exact transaction rounding boundaries for price conversion, discounts, tax if later approved, and line totals; order transition graph and permissions; expiration scheduling/races; all-or-nothing multi-seller reservation and compensation/retry behavior; delivery mapping; cancellation authorization; returns and reversals; payment verification and proof access/retention. Also decide the maximum advance-booking period, how scheduled pickup times relate to the configurable 24-hour default pending-reservation expiry, seller confirmation deadlines, and how future reservations are created, held, changed, and released. Define how scheduled/future orders enter DSS demand and reservation-coverage calculations without double-counting demand or reserved stock. Preserve immediate reservation on valid order submission and the 24-hour default while resolving these details. |
| RF-009 | Purchase-order approval and receipt boundaries; payable recognition and supplier advance accounting; eligibility/timing of expected deliveries as DSS supply. |
| RF-014 | Daily and weekly horizons/windows; sufficient sample sizes; missing, zero, closed, stockout and reversal handling; comparable validation windows; deterministic model tie-breaking; safety-stock and reorder-point formulas; exact replenishment quantity formula and package rounding; overlap rules for reservations and incoming delivery; retained ABC/margin analytics. |
| RF-015 | Alert thresholds, audiences, cadence, delivery channels, exports, and retained historical dashboards. |
| RF-017–018 | Pilot participants, consent, evidence retention, and adviser-confirmed scoring weights. |

No application behavior, schema, or endpoint is considered implemented merely because it appears in this decision record. Follow the RF dependencies in [ISSUES.md](ISSUES.md), and record further owner decisions here before implementing dependent behavior.

## RF-002 verification evidence — 2026-12-24

Local test-only guarded migrations and effective role/privilege checks passed on PostgreSQL 18. Seven tables have RLS enabled, six have FORCE RLS, and 29 policies were reported. PHPUnit passed 120 tests (806 assertions); Pint passed 66 files; React typecheck and production build passed. FAR-R2 Flutter formatting, analysis, 12 widget tests and web build passed. No development database was connected during the test provisioning sequence. These results do not establish fresh hosted CI, native mobile builds, deployment readiness or final RF-002 acceptance. Branch-level stock allocation remains deferred to RF-008.
