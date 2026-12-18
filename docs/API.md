# Proposed marketplace API

Planning contract only; the examples are not implementation evidence or an approved request/response schema. The approved API is versioned REST under Laravel Sanctum. Apply distinct policies by audience: public reads return only published, allow-listed fields; private seller operations require active tenant membership, role, and permission; buyer operations require ownership of the order; platform review operations require explicit reviewer permission and do not imply seller access. Quantities use integer grams and finalized money uses integer centavos. Intermediate calculations use exact decimal arithmetic, with round-half-up at transaction boundaries still to be specified. These illustrative paths follow approved reservation-on-submission and fulfillment behavior, while endpoint details and error format remain to be designed.

|Method and path|Audience|Behavior|
|---|---|---|
|POST /seller-applications|Signed-in applicant|Submit business for review|
|POST /admin/applications/{id}/decision|Platform reviewer|Require explicit reviewer permission; record decision with reason|
|GET /stores|Public|List active storefronts with published offers|
|GET /listings?variety=Jasmine|Public|Compare active offers by store and unit price|
|GET /stores/{slug}/listings|Public|Read a store’s published offers|
|POST /orders|Buyer|Validate lines, split a multi-seller checkout into independent tenant orders, and atomically reserve all initial stock or none|
|GET /me/orders and GET /me/orders/{id}|Buyer|Read only orders owned by the authenticated buyer|
|POST /me/orders/{id}/cancel|Buyer|Cancel only an eligible order owned by the authenticated buyer, under the agreed cutoff|
|GET /me/payments|Buyer|Read payment status and refund history for the buyer's own orders only|

Scope the following seller paths to /businesses/{businessId}. Enforce active membership, role, and permission for each action.

|Method and path|Behavior|
|---|---|
|PATCH /products/{id}|Update private product information|
|PATCH /listings/{id}|Update publication or price|
|POST /receipts and POST /sales|Receive stock or issue a counter sale|
|GET /orders|Read orders for this business|
|POST /orders/{id}/confirm|Advance an eligible reserved order; do not create its reservation here|
|POST /orders/{id}/reject|Record rejection outcome under the approved transition policy|
|POST /orders/{id}/cancel|Cancel under authorization policy and release its reservation once|
|POST /orders/{id}/fulfill|Record fulfillment, reduce physical and reserved stock, and recognize one sale|
|POST /payments/{id}/verify|Authorized personnel verify actual receipt of funds and keep payment separate from order/fulfillment status|
|POST /payments/{id}/refunds|Record auditable refund without conflating a physical return|
|POST /purchase-orders|Create an authorized tenant purchase order|
|POST /purchase-orders/{id}/receipts|Post verified full or partial supplier receipt exactly once|
|GET /restock|Read authorized tenant/branch DSS inputs and advice|

## Comparison response

```json
{"items":[
 {"store":"store-a","listing_id":71,"variety":"Jasmine","price_centavos_per_kg":6200,"sack_g":25000,"in_stock":true,"price_version":3},
 {"store":"store-b","listing_id":82,"variety":"Jasmine","price_centavos_per_kg":6500,"sack_g":25000,"in_stock":true,"price_version":1}
]}
```

## Illustrative pickup request for one seller order

This example shows one seller order, or one seller's portion of a multi-seller checkout. A checkout may include multiple sellers and produces independent seller orders with all-or-nothing initial stock reservation. The example does not prescribe the final cart request schema.

```json
{"store":"store-a","lines":[{"listing_id":71,"quantity_g":50000,"price_version":3}],"pickup_at":"2027-01-08T14:00:00+08:00"}
```

`price_version` is the accepted listing-terms version and changes whenever price or package weight changes. Before creating the order, the server validates submitted versions against current terms. A stale version returns HTTP 409 with updated terms and requires buyer reconfirmation. After validation, snapshot accepted price, discounts, package weight, and other selling terms. The buyer submits independent terms for every seller order produced from the cart.

## Created order

```json
{"id":301,"store":"store-a","status":"pending","total_centavos":310000,"currency":"PHP"}
```

Stock transaction request quantities are positive integer-gram magnitudes; they are distinct from signed ledger movements. Receipts increase physical stock, sales and fulfillment decrease it, and reasoned adjustments may have either sign. Reservations change reserved stock only. Physical and reserved balances are nonnegative, with reserved no greater than physical. A multi-seller order submission reserves all seller orders atomically. Return 201 on creation, 401 for login required, 403 for disallowed actions, 404 for unavailable records, 409 for stock, stale accepted terms, idempotency, or state conflicts, and 422 for invalid quantities. Specific error shape and operation scope remain implementation details.

```json
{"code":"LISTING_TERMS_CHANGED","action":"review_and_reconfirm","items":[{"listing_id":71,"price_centavos_per_kg":6200,"sack_g":25000,"price_version":4}]}
```

Use an Idempotency-Key for writes. Bind keys to caller, operation and business where applicable. Reject changed input with an existing key. Return the original result only after verifying current access. Derive order ownership from the authenticated customer. Never trust a client-supplied price, role, total or business relationship.

