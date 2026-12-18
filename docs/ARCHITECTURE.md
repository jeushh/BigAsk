# Approved RiceFlow architecture and tenant boundaries

The approved direction is a PHP/Laravel multi-tenant modular monolith using PostgreSQL, Inertia.js, React/TypeScript, Tailwind CSS, shadcn/ui, Flutter/Dart, Laravel Sanctum, and a versioned REST API. A shared database and schema hold independent business tenants and their branches. Supabase and unapproved microservices are excluded. This is the target architecture, not a claim that each component is implemented.

```mermaid
flowchart TD
  Web["Seller web workspace"] --> Policy{"Laravel Policy: active tenant membership, role, permission"}
  Policy -->|Allowed| Service["Tenant-scoped business service"]
  Policy -->|Denied| Deny["Deny"]
  Service --> RLS{"PostgreSQL RLS with transaction-local tenant context"}
  RLS --> DB[("Shared PostgreSQL schema")]
  RLS -->|No context or mismatch| Deny
  Flutter["Flutter buyer app"] --> Public["Versioned public offer API, allow-listed fields"]
  Flutter --> Own{"Buyer owns requested order?"}
  Own -->|Yes| History["Buyer order history"]
  Own -->|No| Deny
  Public --> Checkout["Authorized order service"]
  Checkout -->|Selected seller orders, atomic initial reservation| Service
  Reviewer["Platform reviewer"] --> Review{"Explicit reviewer permission"}
  Review -->|Allowed, review scope only| Service
  Review -->|Denied| Deny
```

## Isolation enforcement

- Every private seller operation requires authenticated identity, active membership in the tenant, and the operation's role and permission. Laravel Policies enforce application authorization. Client-supplied tenant identifiers only select context and never grant access.
- PostgreSQL RLS provides a second enforcement layer. Application database roles must not have `BYPASSRLS`; table ownership and migration privileges must not be used by runtime application connections. Exact role grants and policy expressions require an approved implementation design.
- Set tenant context transaction-locally for each operation, validate it against the authenticated membership, and ensure it is cleared on transaction completion. Before implementation, specify behavior for pooled/reused connections, transaction nesting, exceptions, and connections without tenant context. Missing or invalid context must deny access.
- Background jobs, scheduled tasks, reports, exports, cache keys, notifications, and logs must carry and revalidate the intended tenant and actor context. Jobs must not inherit stale session state from a reused connection.
- Use tenant-aware foreign keys and database constraints, including for branches and child records. Test cross-tenant access and integrity at both policy and database layers. Keep audit trails for privileged and material business actions.
- Buyer access is separate from tenant membership. Authenticate the buyer and check ownership on every order read and cancellation. A seller membership does not grant buyer access to another customer's account or history.
- Platform review actions require an explicit reviewer permission and are limited to assigned review functions. Reviewer access does not imply seller membership or access to private stock, sales, suppliers, orders, reports, payments, or DSS.
- Public marketplace queries expose only approved fields from active tenants and published listings. Never return exact stock, costs, private notes, payments, or forecasts. Order creation and seller actions recheck listing, tenant, price-version, buyer, and permission state server-side.

## Transaction and marketplace boundaries

Shared Laravel domain services should own inventory, order, payment, procurement, and financial rules used by web, REST, and background-job entry points. Store quantities as integer grams and finalized money as integer centavos. Use exact decimal intermediates and the approved half-up rounding rule at transaction boundaries, with server-side calculations and immutable transaction snapshots.

Use an auditable perpetual inventory ledger, transactional stock balances, and separate reservations. A valid submitted order reserves available stock. Reservations do not reduce physical stock. Fulfillment reduces physical and reserved stock in one transaction. Cancellation releases reservations once. Direct sales, transfers, damaged-stock removals, and receipts must respect reserved quantities. Apply suitable locks, idempotency, and rollback behavior. Multi-seller checkout creates separate seller orders while the initial reservations are all-or-nothing. Exact transaction and recovery boundaries remain to be designed.

Laravel Sanctum authenticates the approved web/API clients. The REST API is versioned. Define tenant propagation from authenticated requests to service and RLS context, and explicit context injection for authorized marketplace operations, before implementing endpoints. See [DATABASE.md](DATABASE.md), [API.md](API.md), and [BUSINESS_RULES.md](BUSINESS_RULES.md).

## Background work and DSS

Scheduled forecasts and other tenant work execute with explicit tenant and service identity, scoped queries, and auditable triggers. Forecast inputs and results are separated by tenant, branch, and stock item. Only authorized seller roles may request or view private DSS results. The system explains recommendations and never modifies inventory or submits purchase orders without a human action.

## Review and onboarding

Any platform review action requires explicit reviewer permission and is limited to its assigned scope. Adoption of manual seller-application review and seller-status review workflows remains unresolved. If either workflow is adopted, define its permissions, audit trail, activation effects, and suspension effects on open orders and reservations before implementation. Reviewer permission alone never grants seller membership or access to private tenant data. The approved marketplace behavior remains limited to active tenants and published offers. Preserve open-order history and prohibit implicit migration of an order to another seller.

The product role matrix and buyer journey are in [SPEC.md](SPEC.md). Approved decisions and unresolved design questions are in [DECISIONS.md](DECISIONS.md).
