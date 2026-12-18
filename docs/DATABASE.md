# Proposed PostgreSQL tenant data model

Use PostgreSQL with a shared schema as the current planning proposal. Every seller-owned record belongs to one business. Server-side authorization is separate from data integrity: seller operations require active membership, the appropriate role, and permission; buyer operations require ownership of the requested order; platform review operations require an explicit reviewer permission. A business-scoped key or foreign key prevents inconsistent references but does not itself enforce read access.

## Checkout contents and status

The original single-business specification and planning docs are in the base revision of PR #2 (`main`), not in this revised checkout. This checkout does not contain `database/phase0.sql`, migrations, or a database test fixture. The attached Phase 0 ZIP contains a draft SQL sketch for review only. Do not treat that archive as an applied schema or run its commands from this checkout. If the team approves the design, move it into versioned migrations after RF-001 and RF-002. Keep any framework-generated migrations as the single schema history.

## Planned entity groups

| Entity | Ownership and integrity needs |
|---|---|
| User identity and platform role | Global identity. Platform role grants no seller membership. |
| Seller application and review | Applicant, reviewer, decision, reason, timestamps, and retry-safe activation. Manual review remains proposed. |
| Business and membership | Unique public handle; unique user/business membership; role and active state; protect the last active owner. |
| Product and listing | Private product belongs to one business; SKU uniqueness is per business; listing must reference a product in that same business; public field allowlist. |
| Buyer order and line | Buyer and one business per order; immutable accepted price and weight; each line/listing/product must match the order's business. |
| Balance, hold, and movement | Same business and product throughout. Request/transaction input quantities are positive magnitudes. Ledger movement quantities are signed: positive increases and negative decreases physical stock; adjustments may use either sign with a reason. Physical and reserved balances are nonnegative, and reserved ≤ physical when the hold model applies. Whole-gram input is part of the current proposal; canonical units and transaction precision remain undecided. |
| Sale and receipt | Seller-scoped references; one sale effect per fulfilled pickup; counter sales can stand alone; receipt retries cannot add stock twice. |
| Supplier, purchase order, and shipment | All seller-owned; distinguish ordered, expected, inbound, and physically received quantities. |
| Demand and recommendation | Key by business, variety/product, period, and method; store input range, units, missing-history flags, and generation time. |
| Idempotency and audit | Bind request fingerprint/result to actor, operation, and applicable business; record privileged actions. |

Use composite unique keys on `(business_id, id)` and matching composite foreign keys on tenant-owned child records where supported. Apply the same protection to orders, listings, products, stock events, suppliers, and purchases. Keep seller reads and writes scoped through active membership, role, and permission checks; scope buyer order operations through ownership; and gate platform review operations with explicit reviewer permission. Consider row-level security only as an additional defense, with connection/transaction context designed for pooled connections.

## Precision decision gate

The previous spec uses `DECIMAL(10,2)` money and whole package quantities. The supplied SQL sketch instead uses integer grams and integer centavos per kilogram. Neither canonical storage format is approved yet. Before migrations, decide quantity units, display conversion, price precision, rounding mode, accepted input scales, and how price-per-kg comparison relates to pack totals. Never use binary floating point for money or silently mix these representations.

Stock-changing request quantities must be positive magnitudes; zero is not a valid transaction input. A ledger movement quantity is signed and its sign records direction: a receipt or restoration increases physical stock, a sale or deduction decreases it, and an adjustment may increase or decrease it with a reason. These are distinct concepts. Balances may be zero: physical stock ≥ 0, reserved stock ≥ 0, and reserved stock ≤ physical stock when holds apply. When a ledger represents physical stock, its signed movements reconcile to that balance under the selected stock model. The current whole-gram input is a proposal, not a universal precision requirement. Keep canonical units, transaction precision, price representation, conversions, rounding, and stock model unresolved until recorded decisions are made.

