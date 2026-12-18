# RiceFlow decision record

This record separates selected product direction from implementation proposals and unresolved behavior. RF-000R aligns the documentation; it does not approve every proposal below for implementation.

## Selected by the team

- Product name: RiceFlow. The repository remains `jeushh/BigAsk`; retain the academic title in the README.
- Product direction: Option C, integrated private management workspaces plus a shared marketplace for multiple independent Cavite rice traders.
- Selected stack direction: PHP, PostgreSQL, Tailwind CSS, shadcn/ui, and Flutter/Dart. Supabase is excluded.
- The seller owns private products, staff, suppliers, stock, counter sales, orders, reports, and DSS data. Buyers can browse public offers across active stores, choose one seller per order, and access their own order history only.
- The proposed mock milestone is 65 points: access/isolation 10, onboarding/publication 10, inventory 15, counter sales 10, Flutter marketplace/order 10, and per-store DSS 10. The adviser must confirm the weights. RF-009 and RF-015 are outside this proposed milestone.

## Existing repository state and conflicts recorded before reconciliation

The previous tracked docs describe one business and one warehouse, NestJS/TypeScript/TypeORM, a React web app, Expo mobile, an admin/staff/customer role model, delivery and pickup, COD/GCash/bank transfer with proof uploads, a multi-stage order status flow, confirmation-time stock deduction, DECIMAL(10,2) money, whole-package quantities, and a weekly four-week DSS. These requirements conflict with or do not specify the newly selected multi-business marketplace and stack. No application implementation or RF-001 package exists in the current checkout. The supplied Phase 0 ZIP is a separate planning snapshot with a static prototype and draft SQL, not a live implementation.

The following prior requirements are preserved for review rather than silently discarded: HTTPS, secure password hashing, login rate limiting, supplier and purchase-order workflows, low-stock alerts and inventory ledger, delivery and pickup fulfillment, wholesale approval, payment verification and proof storage, order status history and receipts, reports, ABC classification, price/margin trends, weekly forecast methods, and simulated-data labeling. The historical security requirement also specified JWT with expiry; retaining that historical requirement does not select JWT over another authentication mechanism. Historical inventory alerts fired when stock_on_hand ≤ reorder_point and appeared on the dashboard and as staff/admin notifications. Historical notifications were in-app only, with web polling every 30 seconds, mobile refresh on app open and pull-to-refresh, and push out of v1. Alert audience, notification channels, and cadence for the revised multi-tenant platform remain unresolved.

## Proposed, not yet approved for implementation

- Manual platform review of seller applications, with approval, rejection, and suspension. Approval gates seller activation and offer publication.
- One seller per checkout. A buyer may compare offers from multiple sellers, but mixed-seller orders are rejected.
- Pickup checkout with payment on pickup as the first marketplace flow.
- A separate stock hold when a seller confirms an order; physical stock is deducted once at paid collection. Pending orders hold nothing; cancellation releases a hold. This differs from the previous rule that deducted on confirmation and restored stock on cancellation.
- One inventory location per business for the mock milestone. The prior spec explicitly excluded multiple warehouses; future branch support is not decided.
- Existing package concepts plus public price per kg; proposed exact quantities in grams and prices in integer centavos per kg. Storage precision and rounding still require approval.
- A daily DSS based on seven complete local days is proposed in `docs/DSS.md`. The prior weekly four-week forecasting methods, WAPE selection, ABC analysis, procurement inputs, and margin alerts remain documented pending a decision on the RF-014 method and retained analytics.

## Decisions needed before dependent tasks

| Needed before | Decision | Current proposal or conflict |
|---|---|---|
| RF-001 | PHP framework, web integration, authentication, API shape, and package layout | Laravel, Inertia, React/TypeScript, and Sanctum are proposals. Confirm school constraints, team ownership, and how shadcn/ui fits the chosen integration. |
| RF-002–006 | Seller application data, reviewer authority, suspension handling, business location model, membership roles, and last-owner protection | Manual review and one mock location are proposals. Decide what happens to open orders and holds when a seller is suspended. |
| RF-007 | Offer fields, publication rules, buyer-visible availability, retail/wholesale treatment, and whether a web buyer storefront remains in scope | The prior web storefront and approved wholesale tiers remain useful but are not mapped to marketplace publication yet. |
| RF-007–008 | Exact quantity and monetary storage units, price precision, conversions, and rounding | Phase 0 sketch uses grams and centavos; the prior spec uses DECIMAL(10,2) and whole packages. Choose one canonical representation and API format before schema work. |
| RF-008, RF-010, RF-013 | Stock lifecycle and concurrency model | Choose confirmation-time deduction or confirmation-time hold with collection-time deduction. Define counter sales, release, expiry/no-show, retry identity, and ledger effects consistently. |
| RF-011–013 | Checkout and fulfillment contract, cancellation cutoff, status names, pickup scheduling, and payment treatment | One seller and pay on pickup are proposals. Reconcile delivery, fees, online methods, proof uploads, and the earlier status transitions before implementation. |
| RF-009, RF-014 | Purchasing and DSS inputs | Decide which inbound purchase quantities count, what history is eligible, whether DSS uses daily or weekly periods, horizon, low-history handling, and which prior ABC/margin functions remain. |
| RF-015 | Reports, alerts, and privacy | Keep seller reports private. Decide retained report set, schedule, export policy, and notification channels. |
| RF-017–018 | Pilot sites, participants, consent, AI-use constraints, evidence retention, and adviser scoring | No client, participant count, field result, or scoring approval is assumed. |

When a decision is made, record its approver/date and update all affected docs and task acceptance examples together. Do not combine incompatible stock or status models in one implementation.

## Previous order and money contract retained for reconciliation

The earlier single-business spec defined stored statuses `awaiting_stock`, `pending`, `confirmed`, `preparing`, `ready_for_pickup`, `out_for_delivery`, `completed`, and `cancelled` (`placed` was an event). It allowed placement into `pending` or `awaiting_stock`, rechecked awaiting-stock orders after purchase receipt, deducted stock on staff confirmation, blocked non-COD preparation until payment verification, allowed cancellation under stage-specific rules, and wrote every transition to history. The proposal in the Phase 0 snapshot instead uses pending → confirmed → fulfilled, with declined or canceled terminal outcomes and no awaiting-stock, preparing, delivery, or payment-verification state. Select a single state model before RF-013.

The previous checkout allowed delivery or pickup, a configurable flat delivery fee (default zero), and COD, GCash, or bank transfer. GCash/bank transfer required reference number plus JPG/PNG/WebP proof up to 5 MB, served through an authenticated endpoint. The marketplace proposal is pickup with payment at collection. Decide whether to keep any delivery, web storefront, online payment, proof upload, notification, invoice, and receipt workflows before removing or implementing them.

The previous price tiers showed wholesale prices only for retailer customers approved by an administrator; everyone else saw retail prices. The shared marketplace proposal shows public per-kg offers and does not yet specify whether wholesale pricing is private, public, or removed. Decide before RF-007.

The previous spec stored money as `DECIMAL(10,2)`, quantities as whole packages, and order item prices as PHP values. The draft marketplace API and SQL use integer centavos per kg and integer grams. This affects schema, API contracts, comparisons, line totals, and rounding and must be settled before RF-008 or RF-011.

The previous weekly DSS defined in `docs/SPEC.md` is preserved in `docs/DSS.md` alongside the separate daily proposal. Do not claim that weekly rules are superseded until the team approves the RF-014 method.
