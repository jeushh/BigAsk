# RiceFlow decision record

This record distinguishes approved owner decisions from unresolved implementation details and historical requirements. RF-000R aligned the planning baseline. The project owner explicitly approved the eight decision groups below on 18 December 2026. These decisions direct future implementation but do not claim that every rule is implemented.

## Approved by the project owner — 18 December 2026

### RF-003-R1 — authentication and authorization contract

The owner approved the RF-003-R1 token/session policy and permission matrix. Mobile bearer tokens expire after seven days (10,080 minutes), matching the protected database token issuance function; Sanctum's global expiration must not exceed this ceiling. Web sessions expire after 120 minutes of inactivity. Do not add automatic refresh tokens. Preserve password hashing and rehashing, five login attempts per minute, session regeneration at login, invalidation and CSRF regeneration at logout, and server-side token revocation. Production deployment requires HTTPS and secure session cookies. Local HTTP remains a development-only setting.

Seller authorization requires an authenticated user, an active membership for the selected `business_id`, and permission for the specific operation. Approved permissions are `inventory.view` (owner and inventory staff; cashier visibility is limited to a POS projection), `inventory.receive` (owner and inventory staff), `pos.sales.create` (owner and cashier), `suppliers.costs.view` (owner), `products.manage` (owner), `suppliers.manage` (owner), `listings.manage` (owner), `staff.manage` (owner), `reports.financial.view` (owner), and `dss.view` (owner). Cashier POS projection may expose product identity/name, selling price, implemented selling units, and available sellable stock only. It must not expose supplier costs or private supplier information, margins, movement history, damaged stock, reports, or forecasts. `pos.products.view` or an equivalent restricted projection is required. `platform.sellers.review` requires an explicitly authorized reviewer; assignment is unresolved. `buyer.orders.view_own` applies to any authenticated account only when personal order ownership is proven.

These are approved requirements, not claims that each permission or resource exists. See RF-003-R2 below for the approved multi-role membership and legacy handling decisions. RF-004 review, RF-005 registration, RF-006 staff administration UI, RF-007 listing management, RF-008+ inventory, RF-010 POS, RF-011–013 orders, reporting, and DSS remain future modules.

### RF-003-R2 — multi-role seller memberships

The owner approved Option B: one logical membership per user and `business_id`, with zero or more predefined seller role assignments (`owner`, `inventory_staff`, `cashier`) attached to that membership. Effective permissions are the union of those predefined roles only while the membership is active. Roles are tenant-specific; there are no arbitrary/custom roles, wildcard grants, or owner platform-administrator bypass. A buyer account has no seller permission unless it separately has an active seller membership. Reviewer permission remains independent and does not grant seller access.

Existing owner memberships retain their owner authorization without duplicate assignment. Existing generic `staff` memberships remain present but unassigned, and fail closed for private seller operations until an authorized owner explicitly assigns one or more approved roles. Existing `customer` identities and historical membership references are preserved; no seller role is inferred. Unknown role values fail closed and are reported, never promoted automatically. Migration assignment provenance is marked as migration-created without fabricating a human actor. Explicit staff-role assignment and revocation require an authenticated actor with active owner authorization in the same business, a valid target membership and predefined role, atomic audit logging, and protection against removing/demoting the last active owner. Ownership transfer remains outside this authorization until its workflow is approved.

The preferred normalized design is a membership-role association with uniqueness and tenant-consistent foreign keys, plus tenant-scoped immutable-to-runtime audit events. Exact schema and restricted function/grant mechanics remain implementation details subject to preserving RF-002 RLS and protected membership boundaries. If ordinary runtime credentials cannot safely mutate role assignments, use a narrowly scoped trusted function or defer the endpoint; never grant broad membership DML. The pre-remediation local run verified the applied migration and tested privileges in `riceflow_test`. See the separate RF-003 evidence below for remaining checks. Reviewer provisioning/assignment and buyer-order ownership evidence remain dependent acceptance gates.

Membership role mutations serialize with transaction-scoped advisory locks keyed by `hashtextextended('riceflow:membership-role:' || business_id || ':' || user_id, 0)`. Assignment and revocation acquire the actor and target membership keys in ascending user ID order, acquiring a key only once when both IDs are equal. Any future membership status mutation that can affect active-role authorization must acquire the same key for every affected `(business_id, user_id)` before checking or changing status, in the same transaction. A mutation affecting multiple users must acquire every key in ascending user ID order before its status checks or writes to avoid lock-order deadlocks. Preserve this contract in future membership lifecycle work; ownership transfer remains out of scope.

### RF-003 FAR-01 — deferred by the owner on 2026-12-25

**Open, high priority. Resolve before shipping RF-006 staff role assignment.** Preserve the approved permission matrix and current receiving behavior in RF-003. The receipt endpoint still requires and stores `supplier_id` and `total_centavos` from both owners and inventory staff. This allows staff to supply cost inputs even though supplier-cost visibility is owner-only. Response filtering alone cannot resolve that input risk.

Before RF-006 ships, approve and implement a safe input contract and prove that inventory staff can receive stock within their authority without reading or controlling protected supplier costs. Include tests for a person holding both staff roles. The full purchase-order receiving design belongs to RF-008/RF-009. That later design does not move the RF-006 release gate.

### RF-003 API contracts

- Business discovery returns the active membership's `roles` array. Consumers must not infer access from a singular legacy role or depend on the order of the array. Server-side policies remain authoritative.
- A successful movement API response includes `id`, `business_id`, `product_id`, `kind`, `grams` and `created_at`. Authorized owners and cashiers see the server-recorded selling price per sack and the sale total on their own sale response or retry. This does not grant access to movement history. Only an owner receives the supplier ID and receipt total on a receipt. Combining cashier and inventory staff roles grants no supplier-cost visibility. Internal actor IDs, request hashes and idempotency keys stay out of these responses.
- Retry identity is scoped to the business and bound to the actor and normalized operation payload. An identical authorized retry returns the original movement. A different authorized actor reusing the key in the same business receives HTTP 409. No second movement or stock change may occur. A new key is a new operation.

### D-02 implementation clarification — canonical business key

The owner-approved RF-002-B/C/D implementation clarification selects `business_id` as the canonical database tenant identifier. Existing memberships, products, suppliers, stock movements, inventory services, and composite foreign keys use `business_id`. Preserve those identities and relationships. Do not add a parallel `tenant_id` column. One independent business is one tenant, branches belong to their parent business, and users may hold separately authorized memberships in multiple businesses. This clarification only resolves the identifier naming conflict in D-02 and does not waive the approved membership, authorization, RLS, or isolation requirements.

RLS implementation boundary identified during RF-002-B/C/D-R1: PostgreSQL custom settings set by a shared application connection are mutable by that connection and cannot independently prove the authenticated actor or active membership. Policies that trust only a caller-set `business_id` or `user_id` would therefore be unsafe. RF-002-R3 has authored source for versioned HMAC-SHA-256 context bound to actor, scope, business, backend PID, transaction ID, issue/expiry times, nonce, key ID, and database audience. A transaction-local setting carries the token, and protected PostgreSQL functions verify it and current membership. Actor-only discovery and seller-bound contexts are separate. Runtime credentials cannot read the verification table or directly read token rows. The application token signer uses dedicated configuration, not `APP_KEY`. The personal access token table remains owned by the environment migration role and has RLS enabled without FORCE. The exact-hash verifier is owned by the environment-specific non-login helper role and receives a verifier-only SELECT policy. Application roles have no direct token SELECT. Source readiness does not establish runtime enforcement. Local test PostgreSQL provisioning and restricted-role verification passed on 2026-12-24 (see RF-002 verification evidence below). The RF-002 hosted run is recorded below. Development and deployment provisioning require separate verification. Future public marketplace access requires a separately constrained published-field surface.

### D-01 — Technology stack

- Backend: PHP with Laravel. Database: PostgreSQL.
- Web integration: Inertia.js with React and TypeScript.
- Web styling and components: Tailwind CSS and shadcn/ui.
- Mobile application: Flutter and Dart.
- Authentication: Laravel Sanctum. API: versioned REST.
- Architecture: multi-tenant modular monolith. Supabase is excluded. Do not introduce microservices without explicit approval.

### D-02 — Multi-tenant architecture and access

- Use one shared PostgreSQL database and schema. Each independent rice business is a tenant, and each tenant may have multiple branches. Users may belong to multiple tenants.
- Membership, roles, and permissions are tenant-specific. Identify tenant-owned records by `business_id` under the RF-002 clarification, with tenant-aware foreign keys and database constraints.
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

## Historical implementation snapshot and later changes

The initial planning snapshot predates RF-002 and RF-003. The dated evidence below supersedes its status observations. D-01 through D-08 remain in effect.

- `backend/database/migrations/2026_12_16_000001_create_riceflow_tables.php` introduced integer grams and centavos, physical and reserved balances, `business_id` and legacy membership types. Later migrations added branches, signed tenant context, RLS, membership roles and audit records. Branch stock allocation remains open for RF-008.
- `backend/app/Services/InventoryService.php` and `backend/app/Http/Controllers/InventoryController.php` implement receipt and whole-sack direct sale paths. The inspected routes do not show order submission, multi-seller checkout, reservation-on-submission, fulfillment, cancellation, transfers, or damaged-stock workflows. Existing inventory code is partial relative to D-03, D-04, and D-06.
- `backend/app/Services/RestockingBaseline.php` implements a seven-day heuristic with supplied safety and confirmed-demand inputs. The inspected service does not implement the approved SMA/WMA/SES candidate selection or time-ordered MAE validation, daily-and-weekly forecast history, or the full D-08 requirement set.
- The repository has Laravel, Flutter, migration, and CI files, so the former planning-only baseline no longer describes this checkout. File presence alone does not establish RF-001 completion. The documentation task did not run application tests or builds.

## Remaining decisions and technical details

| Needed before | Open detail |
|---|---|
| Deployment | Verify RLS, helper ownership, signing configuration, grants, key rotation, HTTPS and secure cookies in the target environment. |
| RF-003 | Repeat the guarded local suite after remediation and verify hosted CI for the exact RF-003 commit. |
| RF-006 release | Close FAR-01 before shipping staff role assignment. Keep the full purchase-order workflow in RF-008/RF-009. |
| RF-004–006 | Reviewer permission assignment; seller suspension effects on open orders, reservations, payments, and branches; staff administration and membership lifecycle safeguards, including last-owner protection. Preserve the approved RF-003 matrix. |
| RF-007 | Public marketplace fields and coarse availability; wholesale eligibility and visibility; seller package/minimum-quantity configuration and offer version contract. |
| RF-008–010 | Stock-balance and ledger schema; reservation representation; transaction/idempotency boundaries; transfer and damaged-stock workflow; exact WMA costing precision and residual reconciliation. |
| RF-011–013 | Exact transaction rounding boundaries for price conversion, discounts, tax if later approved, and line totals; order transition graph and permissions; expiration scheduling/races; all-or-nothing multi-seller reservation and compensation/retry behavior; delivery mapping; cancellation authorization; returns and reversals; payment verification and proof access/retention. Also decide the maximum advance-booking period, how scheduled pickup times relate to the configurable 24-hour default pending-reservation expiry, seller confirmation deadlines, and how future reservations are created, held, changed, and released. Define how scheduled/future orders enter DSS demand and reservation-coverage calculations without double-counting demand or reserved stock. Preserve immediate reservation on valid order submission and the 24-hour default while resolving these details. |
| RF-009 | Purchase-order approval and receipt boundaries; payable recognition and supplier advance accounting; eligibility/timing of expected deliveries as DSS supply. |
| RF-014 | Daily and weekly horizons/windows; sufficient sample sizes; missing, zero, closed, stockout and reversal handling; comparable validation windows; deterministic model tie-breaking; safety-stock and reorder-point formulas; exact replenishment quantity formula and package rounding; overlap rules for reservations and incoming delivery; retained ABC/margin analytics. |
| RF-015 | Alert thresholds, audiences, cadence, delivery channels, exports, and retained historical dashboards. |
| RF-017–018 | Pilot participants, consent, evidence retention, and adviser-confirmed scoring weights. |

No application behavior, schema, or endpoint is considered implemented merely because it appears in this decision record. Follow the RF dependencies in [ISSUES.md](ISSUES.md), and record further owner decisions here before implementing dependent behavior.

## RF-002 verification evidence

- Local verification on 2026-12-24 used PostgreSQL 18 and the guarded test database. The report recorded seven RLS tables, six forced, and 29 policies. PHPUnit passed 120 tests with 806 assertions. Pint checked 66 files. React typecheck, production build, Flutter formatting, analysis, 12 widget tests and web build passed.
- [GitHub Actions run 51619710877](https://github.com/jeushh/BigAsk/actions/runs/51619710877) succeeded for the RF-002 push at `02aa81c001140bcc40b7ed029424cce09a22f82d`. The hosted backend ran 120 tests with 807 assertions. The Flutter job passed. These results cover only that commit.

## RF-003 verification evidence — 2026-12-25

- The owner’s local run before FAR remediation recognized the applied membership migration in `riceflow_test`, checked ownership, grants, RLS, constraints and legacy-owner backfill, then verified both runtime identities and the signed tenant context. The guarded run completed with 241 PHPUnit tests, 1,817 assertions and 12 Flutter tests. The runtime-only path reused the earlier frontend build.
- **RF-003 hosted CI pending. RF-003 acceptance remains open.** Run the updated guarded suite and record the exact RF-003 commit, workflow URL and final job results after a future authorized push. The previous local totals and RF-002 hosted result do not cover this remediation.
- Pending evidence includes reviewer provisioning and authorization in RF-004 and buyer order ownership in RF-011–013. Development and deployment verification, including HTTPS and secure cookies, and native Android/iOS builds remain separate from the test database and web results.

- FAR-R1 local guarded verification subsequently passed 245 PHP tests (1,927 assertions), Pint (80 files), TypeScript, Vite, 12 Flutter tests, analysis and web build. The already-applied migration was verified only. FAR-R2 introduces a restricted web POS destination and a missing-amount placeholder; its regression and hosted CI evidence remain pending. FAR-01 remains a mandatory RF-006 release gate.

- Final local run on 2026-12-25 after remediation: 247 PHPUnit tests, 1,952 assertions and 12 Flutter tests passed. This run includes FAR-R2 and supersedes the pending FAR-R2 regression note above. Hosted CI for the RF-003 commit is pending.
