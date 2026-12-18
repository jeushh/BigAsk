# Proposed PostgreSQL tenant data model

Use PostgreSQL with a shared schema as the current planning proposal. Every seller-owned record belongs to one business, and every private query still requires server-side membership authorization. A business-scoped key or foreign key prevents inconsistent references but does not itself enforce read access.

## Checkout contents and status

The current checkout contains the original single-business specification and planning docs. It does not contain `database/phase0.sql`, migrations, or a database test fixture. The attached Phase 0 ZIP contains a draft SQL sketch for review only. Do not treat that archive as an applied schema or run its commands from this checkout. If the team approves the design, move it into versioned migrations after RF-001 and RF-002. Keep any framework-generated migrations as the single schema history.

## Planned entity groups

| Entity | Ownership and integrity needs |
|---|---|
| User identity and platform role | Global identity. Platform role grants no seller membership. |
| Seller application and review | Applicant, reviewer, decision, reason, timestamps, and retry-safe activation. Manual review remains proposed. |
| Business and membership | Unique public handle; unique user/business membership; role and active state; protect the last active owner. |
| Product and listing | Private product belongs to one business; SKU uniqueness is per business; listing must reference a product in that same business; public field allowlist. |
| Buyer order and line | Buyer and one business per order; immutable accepted price and weight; each line/listing/product must match the order's business. |
| Balance, hold, and movement | Same business and product throughout; enforce nonnegative physical and held amounts and held ≤ physical if the hold model is selected. |
| Sale and receipt | Seller-scoped references; one sale effect per fulfilled pickup; counter sales can stand alone; receipt retries cannot add stock twice. |
| Supplier, purchase order, and shipment | All seller-owned; distinguish ordered, expected, inbound, and physically received quantities. |
| Demand and recommendation | Key by business, variety/product, period, and method; store input range, units, missing-history flags, and generation time. |
| Idempotency and audit | Bind request fingerprint/result to actor, operation, and applicable business; record privileged actions. |

Use composite unique keys on `(business_id, id)` and matching composite foreign keys on tenant-owned child records where supported. Apply the same protection to orders, listings, products, stock events, suppliers, and purchases. Keep private reads scoped through the authorized membership or buyer policy. Consider row-level security only as an additional defense, with connection/transaction context designed for pooled connections.

## Precision decision gate

The previous spec uses `DECIMAL(10,2)` money and whole package quantities. The supplied SQL sketch instead uses integer grams and integer centavos per kilogram. Neither canonical storage format is approved yet. Before migrations, decide quantity units, display conversion, price precision, rounding mode, accepted input scales, and how price-per-kg comparison relates to pack totals. Never use binary floating point for money or silently mix these representations.

The approved stock model also determines whether balances need a held quantity and which movement/event types exist. Keep that schema unresolved until the team chooses confirmation-time deduction or confirmation-time hold.
