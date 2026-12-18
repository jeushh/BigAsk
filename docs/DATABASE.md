# Approved PostgreSQL tenant data direction

Use PostgreSQL with a shared database and schema. Each independent rice business is a tenant with possible multiple branches. Every tenant-owned record includes `tenant_id`; tenant-aware keys and foreign keys enforce consistent references. Laravel Policies and PostgreSQL Row-Level Security are both required. Buyer ownership checks and explicit platform reviewer permissions are separate from tenant membership. Exact RLS policies, runtime/migration roles, and safe tenant context remain to be designed. Runtime application roles must not bypass RLS.

## Checkout contents and status

The original single-business specification and planning docs are in the base revision of PR #2 (`main`), not in this revised checkout. This checkout contains Laravel migration files under `backend/database/migrations/`, including the current RiceFlow tables migration. Their presence records existing implementation work, not compliance with the approved tenant and branch architecture, RLS requirements, or RF-001 acceptance. The inspected schema still requires reconciliation against the decisions in this document. The checkout does not contain `database/phase0.sql` or a database test fixture. The attached Phase 0 ZIP contains a draft SQL sketch for review only. Do not treat that archive as an applied schema or run its commands from this checkout. Preserve the existing migration history and resolve any schema changes through the authorized implementation task after the required design details are approved.

## Planned entity groups

| Entity | Ownership and integrity needs |
|---|---|
| User identity and platform role | Global identity. Platform role grants no seller membership. |
| Seller application and review | Applicant, reviewer, decision, reason, timestamps, and retry-safe activation. Review and reviewer-permission administration details remain open. |
| Tenant, branch, and membership | Tenant and branch ownership; unique public handle; unique user/tenant membership; tenant-specific role and permission; protect the last active owner. |
| Product and listing | Private product belongs to one business; SKU uniqueness is per business; listing must reference a product in that same business; public field allowlist. |
| Buyer order and line | Buyer ownership; separate seller orders by tenant for multi-seller checkout; initial reservation is all-or-nothing. Immutable accepted price, discount, packaging, and relevant COGS snapshots. |
| Balance, reservation, and movement | Tenant, branch, and stock item throughout. Store quantities as integer grams using PostgreSQL `BIGINT`. Positive transaction magnitudes; signed ledger movements; separate physical and reserved balances; no negative balances or overselling. |
| Sale, payment, refund, and receipt | Tenant-scoped references. Recognize sales on fulfillment or completed walk-in sale. Keep payments separate from revenue recognition and order/fulfillment status. Private proof, verified receipt of funds, duplicate prevention, and auditable refund history. |
| Supplier, purchase order, shipment, and payable | Tenant-owned suppliers and purchases; authorized approval; ordered/inbound/received quantities; partial verified receipts; weighted-average cost update; payables, partial payments, and separately tracked advances. |
| Demand and recommendation | Key by tenant, branch, stock item, period, and method; preserve inputs, units, missing/zero/stockout distinctions, model parameters, validation, accuracy, and generation time. |
| Idempotency and audit | Bind request fingerprint/result to actor, operation, and applicable tenant; record privileged and material business actions. |

Use composite unique keys on `(tenant_id, id)` and matching composite foreign keys on tenant-owned child records, including tenant/branch relationships. Apply the same protection to orders, listings, products, stock events, suppliers, and purchases. Keep seller reads and writes scoped through active membership, role, and permission checks; scope buyer order operations through ownership; gate platform review operations with explicit reviewer permission; and enforce tenant boundaries with RLS. Specify safe non-bypass runtime roles, restricted ownership/migration roles, transaction-local context, connection-pool reuse and cleanup, nested transactions, and background-job context before implementation. Marketplace order creation is authorized seller-scoped service work and requires explicit tenant context per seller order. No missing or stale context may broaden access.

## Approved precision and remaining calculation details

Store quantities as integer grams in PostgreSQL `BIGINT`, with a one-gram minimum precision. Store finalized money as integer centavos in PostgreSQL `BIGINT` and initial currency PHP. Use exact decimal arithmetic for intermediate values and round half-up at explicitly defined transaction boundaries. Sub-gram precision is rejected without silent rounding. Package sales use whole package counts, and weight sales may use fractional kilograms. Keep accepted package weights and selling terms in transaction snapshots.

Round line totals before summing the order subtotal. The precise boundaries for per-kg conversion, discounts, intermediate calculations, and costing residual reconciliation remain open. Use moving weighted average financial costing, retain sufficient internal precision, and reconcile rounding residuals. Physical stock rotation may independently use FIFO. Historical `DECIMAL(10,2)` and whole-package-only storage are superseded where they conflict with these decisions.

Stock-changing transaction inputs must be positive magnitudes; zero is invalid. Signed ledger movements express direction. Balances may be zero but cannot be negative. Keep separate physical and reserved balances, with reserved no greater than physical. Receipt, sale, reservation, fulfillment, cancellation, reversal, transfer, and damaged-stock entries must reconcile under the approved lifecycle and stay within one transaction where they represent one business event.

## RLS and transaction-context design gate

Before schema or service implementation, specify exact policies and safe database roles, including ownership and migration privileges, `FORCE ROW LEVEL SECURITY` applicability, controlled public-marketplace reads, authorized multi-tenant checkout writes, transaction-local tenant context, pooled connection cleanup/reuse, nested transactions, and background jobs. Runtime roles must not bypass RLS. Missing or mismatched tenant context must deny private seller access. Cross-tenant integration tests and audit logging are required.

