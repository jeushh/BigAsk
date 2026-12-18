# Proposed marketplace API

Planning contract only; no endpoints are implemented or approved yet. Use a versioned API and resolve identity on the server. Apply distinct policies by audience: public reads return only published, allow-listed fields; private seller operations require active business membership, role, and permission; buyer operations require ownership of the order; platform review operations require explicit reviewer permission and do not imply seller access. The example gram and centavo fields are illustrative proposal terms; canonical units, money representation, conversions, and rounding remain unresolved. These paths use the proposed hold and pickup flow. Resolve the framework, transport, and error format before implementation.

|Method and path|Audience|Behavior|
|---|---|---|
|POST /seller-applications|Signed-in applicant|Submit business for review|
|POST /admin/applications/{id}/decision|Platform reviewer|Require explicit reviewer permission; record decision with reason|
|GET /stores|Public|List active storefronts with published offers|
|GET /listings?variety=Jasmine|Public|Compare active offers by store and unit price|
|GET /stores/{slug}/listings|Public|Read a store’s published offers|
|POST /orders|Buyer|Validate all lines against one active seller and create a pending order|
|GET /me/orders and GET /me/orders/{id}|Buyer|Read only orders owned by the authenticated buyer|
|POST /me/orders/{id}/cancel|Buyer|Cancel only an eligible order owned by the authenticated buyer, under the agreed cutoff|

Scope the following seller paths to /businesses/{businessId}. Enforce active membership, role, and permission for each action.

|Method and path|Behavior|
|---|---|
|PATCH /products/{id}|Update private product information|
|PATCH /listings/{id}|Update publication or price|
|POST /receipts and POST /sales|Receive stock or issue a counter sale|
|GET /orders|Read orders for this business|
|POST /orders/{id}/confirm|Reserve available stock|
|POST /orders/{id}/decline|Decline a pending order|
|POST /orders/{id}/cancel|Release any confirmed hold|
|POST /orders/{id}/fulfill|Record payment, collection and one sale|
|GET /restock|Read owner-only DSS inputs and advice|

## Comparison response

```json
{"items":[
 {"store":"store-a","listing_id":71,"variety":"Jasmine","price_centavos_per_kg":6200,"sack_g":25000,"in_stock":true,"price_version":3},
 {"store":"store-b","listing_id":82,"variety":"Jasmine","price_centavos_per_kg":6500,"sack_g":25000,"in_stock":true,"price_version":1}
]}
```

## Pickup request

```json
{"store":"store-a","lines":[{"listing_id":71,"quantity_g":50000,"price_version":3}],"pickup_at":"2027-01-08T14:00:00+08:00"}
```

`price_version` is the accepted listing-terms version and changes whenever the listing price or pack weight changes. Before creating the order, the server validates the submitted version against the current listing. A stale version returns HTTP 409 with the updated terms and requires buyer reconfirmation. After successful validation, snapshot the accepted price and pack weight.

## Created order

```json
{"id":301,"store":"store-a","status":"pending","total_centavos":310000,"currency":"PHP"}
```

Stock transaction request quantities are positive magnitudes; they are not signed ledger movements. Ledger movements use a signed quantity to show direction: receipts/restorations increase physical stock, sales/deductions decrease it, and adjustments may have either sign with a reason. The proposed whole-gram input is not an approved universal precision requirement. Physical and reserved balances remain nonnegative; where holds apply, reserved stock cannot exceed physical stock. Return 201 on creation, 401 for login required, 403 for disallowed actions, 404 for unavailable records, 409 for stock, stale accepted terms or state conflicts and 422 for invalid quantities or mixed stores. Example stale-terms response follows.

```json
{"code":"LISTING_TERMS_CHANGED","action":"review_and_reconfirm","items":[{"listing_id":71,"price_centavos_per_kg":6200,"sack_g":25000,"price_version":4}]}
```

Use an Idempotency-Key for writes. Bind keys to caller, operation and business where applicable. Reject changed input with an existing key. Return the original result only after verifying current access. Derive order ownership from the authenticated customer. Never trust a client-supplied price, role, total or business relationship.

