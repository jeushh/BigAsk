# Historical specification — superseded by ../SPEC.md

This file is a historical, superseded, non-authoritative specification. Current approved requirements and implementation guidance are in [../../AGENTS.md](../../AGENTS.md), [../DECISIONS.md](../DECISIONS.md), [../SPEC.md](../SPEC.md), and [../BUSINESS_RULES.md](../BUSINESS_RULES.md). Preserve the requirement identifiers and original wording below for historical traceability. Do not implement from this archived specification without checking the current decisions.

Draft v1.0 | December 2026 | BSIT capstone project | Handoff document for implementation

## 1. Purpose and scope

Build a web-based integrated management platform for a rice trading business in Cavite, with a decision support system (DSS) and a customer mobile application. Working title: Development of a Web-Based Integrated Management Platform for Rice Trading with DSS and Mobile Application in Cavite.

Modules in v1:

- Inventory management
- Procurement (suppliers and purchase orders)
- E-commerce ordering (web and mobile)
- DSS (demand forecasting, reorder recommendations, product classification, price and margin trends)
- Customer mobile app
- Reports and dashboard

Out of scope for v1: customer credit terms (utang), a real online payment gateway, multiple branches or warehouses, supplier logins, delivery route optimization, machine-learning models, partial receiving of purchase orders.

## 2. Assumptions

- There is no real client yet. The system is designed for a generic rice trading business with one warehouse that sells to retailers (sari-sari stores, carinderia) and to walk-in or individual customers.
- The DSS runs on simulated sales data until real data is available. Simulated data must be clearly labeled as simulated in every document and demo.
- Currency is PHP. Timezone is Asia/Manila (store timestamps in UTC, display in Manila time).
- Products are sold per package (for example a 25 kg or 50 kg sack). Quantities are whole numbers.

## 3. Users and roles

- Admin: owner or manager. Full access. Approves retailer accounts, manages users, prices, DSS settings and reports.
- Staff: processes orders, verifies payments, manages inventory, creates purchase orders, receives deliveries. Cannot manage users or DSS settings.
- Customer: uses web or mobile. Browses, orders, uploads payment proof, tracks orders. Customer types: retailer (gets wholesale price once approved by admin) and walk\_in (retail price).
- Suppliers are records managed by staff. They are not system users in v1.

## 4. Confirmed tech stack

- Backend: Node.js with TypeScript and NestJS. REST API, JWT authentication, role-based access control, and TypeORM.
- Database: PostgreSQL only. TypeORM up/down migrations and seed scripts are required.
- Web: React. Admin and staff dashboard plus customer storefront. Responsive.
- Mobile: Expo managed React Native customer app using the same REST API as the web. There is no shared package or monorepo tooling in v1.
- DSS: implemented inside the backend as a service module with a scheduled job. No separate ML service.
- Testing: Jest unit tests for pricing, stock, status transitions and forecasting. API tests for the full order flow.

## 5. Functional requirements

### 5.1 Authentication and users

- FR-A1: Register and log in with email and password. Passwords are hashed (argon2 or bcrypt).
- FR-A2: On registration a customer chooses customer\_type. A retailer pays retail price until an admin sets wholesale\_approved to true.
- FR-A3: Admin can create staff accounts and deactivate users.
- FR-A4: Role-based access is enforced on the server for every endpoint.

### 5.2 Products

- FR-P1: CRUD for products: name, variety, package\_kg, retail\_price, wholesale\_price, reorder\_point, lead\_time\_days, is\_active, image.
- FR-P2: Changing a price never changes past orders, because order items store unit\_price.
- FR-P3: Products with history are deactivated (is\_active = false), never hard-deleted.

### 5.3 Inventory

- FR-I1: stock\_on\_hand changes only through stock movements, inside a database transaction. Direct edits are not allowed.
- FR-I2: Movement types: purchase\_receipt (positive), sale (negative), order\_cancelled (positive), adjustment (positive or negative, reason required, for example damage or recount).
- FR-I3: Stock can never go below zero (database check constraint plus service validation).
- FR-I4: Low-stock alert when stock\_on\_hand is at or below reorder\_point. Shown on the dashboard and sent as a notification to staff and admin.
- FR-I5: Stock ledger view per product, filterable by date and type.

### 5.4 Procurement

- FR-R1: CRUD for suppliers.
- FR-R2: Purchase orders move through draft, ordered, received, cancelled. Each has items with qty and unit\_cost.
- FR-R3: Receiving a purchase order (full receive only in v1) creates purchase\_receipt movements, updates stock, sets received\_at, then re-checks orders in awaiting\_stock.
- FR-R4: Track payment\_status of each purchase order (unpaid or paid) to monitor payables.
- FR-R5: From a low-stock alert or an awaiting\_stock order, staff can create a draft purchase order prefilled with the DSS suggested quantity.

### 5.5 Orders and e-commerce

- FR-O1: Customers browse active products. The price shown depends on their tier: wholesale\_price for approved retailers, retail\_price for everyone else.
- FR-O2: Cart and checkout: choose delivery\_type (delivery or pickup), delivery\_address (for delivery) and payment\_method (cod, gcash or bank\_transfer). Delivery uses the flat fee in settings, which defaults to 0; no delivery coverage check is performed in v1.
- FR-O3: On placing an order the server recomputes all prices (never trust client prices), snapshots unit\_price on each item, copies the current delivery fee to orders.delivery\_fee, and computes the total.
- FR-O4: On placement, check stock for every item. If all items are available the status is pending. If any item is short the status is awaiting\_stock, no stock is deducted, staff are notified and a draft purchase order can be suggested.
- FR-O5: When staff confirm a pending order, stock is deducted (movement type sale) atomically, using row locks so two orders cannot oversell the same stock.
- FR-O6: For gcash and bank\_transfer the customer submits reference\_no and a JPG, PNG, or WebP proof image no larger than 5 MB. Staff verify or reject it. A non-COD order cannot move to preparing until its payment is verified. For COD, staff record the payment when the order is completed.
- FR-O7: Status flow as defined in section 6. Every transition is written to order status history.
- FR-O8: A customer can cancel before preparing. Staff can cancel with a reason. Cancelling after stock was deducted restores stock with an order\_cancelled movement.
- FR-O9: Order history, a reorder button, and an in-app notification for each status change.
- FR-O10: Printable invoice or receipt for each order.

### 5.6 Reports and dashboard

- Dashboard: today's sales, pending orders, awaiting\_stock orders, low-stock items, top products in the last 30 days.
- Reports with date range and CSV export: sales by product, sales by customer type, inventory valuation (stock\_on\_hand times latest unit\_cost), purchase history by supplier, stock ledger. Products without received cost are listed as "No cost data", excluded from the total, and accompanied by a warning.

### 5.7 Customer mobile app

- Register and log in, browse catalog, cart, checkout, upload payment proof, track orders, order history, reorder, notifications, profile and addresses.
- Staff screens on mobile are out of scope for v1.

### 5.8 Non-functional requirements

- Security: HTTPS, hashed passwords, JWT with expiry, input validation, login rate limiting, no secrets in the repository (provide .env.example). Payment proofs are stored on server disk under gitignored uploads/, behind a storage interface, and served only through an authenticated endpoint.
- Data privacy: collect only necessary personal data, in line with the Data Privacy Act of 2012 (RA 10173).
- Money is stored as DECIMAL(10,2), never floating point.
- All list endpoints are paginated.
- Stock and order operations run in database transactions.
- Notifications are in-app only. The web polls every 30 seconds; mobile refreshes notifications on app open and pull-to-refresh. Push notifications are out of scope for v1.
- README explains setup, seeding, running tests and backing up the database.
- Web is responsive. Customer pages are mobile-first.

## 6. Order status flow

Stored statuses: awaiting\_stock, pending, confirmed, preparing, ready\_for\_pickup, out\_for\_delivery, completed, cancelled. `placed` is an order-placement event, not a stored status.

Transitions:

- placed -> pending if stock is sufficient, otherwise awaiting\_stock.
- awaiting\_stock -> pending automatically after a purchase order is received and stock is now sufficient (checked oldest order first, staff notified). awaiting\_stock -> cancelled is allowed.
- pending -> confirmed (staff action, stock is deducted) or cancelled.
- confirmed -> preparing (blocked for non-COD until payment is verified) or cancelled (stock restored).
- preparing -> ready\_for\_pickup (pickup orders) or out\_for\_delivery (delivery orders). Only an admin can cancel at this point, and stock is restored.
- ready\_for\_pickup or out\_for\_delivery -> completed.

## 7. DSS specification

### 7.1 Demand data

Weekly demand per product = sum of order\_items.qty for orders that are not cancelled, grouped by the week (Monday start, Manila time) of orders.created\_at. Weeks with no orders count as 0. Orders in awaiting\_stock are included because they represent real demand.

### 7.2 Demand forecast

- Horizon: next 4 weeks per active product. Runs weekly as a scheduled job and on demand by an admin.
- Candidate methods: 4-week moving average, simple exponential smoothing (alpha tried from 0.1 to 0.9 in steps of 0.1), and Holt's linear trend method.
- Method selection: hold out the last 4 weeks, forecast them with each method, and pick the lowest WAPE, where WAPE = sum of absolute errors divided by sum of actual demand. Do not use MAPE because weeks with zero demand break it.
- Minimum history is 8 weeks. With less, use the simple average and mark confidence as low. With all-zero history, forecast 0 and set WAPE to null. If no forecast exists yet, the UI displays "No forecast yet".
- Output goes to the forecasts table: predicted\_qty (rounded up, never below 0), method, wape, generated\_at. Each run inserts new rows. The UI reads the latest generated\_at.

### 7.3 Reorder recommendation

Window: the last 12 weeks of weekly demand (use what exists, minimum 4 weeks). Let d\_w be the average weekly demand, sigma\_w the standard deviation of weekly demand, L the product's lead\_time\_days, and Z the service level factor (default 1.65, about 95 percent, configurable by admin).

- Safety stock SS = Z x sigma\_w x sqrt(L / 7)
- Reorder point ROP = d\_w x (L / 7) + SS
- Suggested order quantity = (average predicted weekly demand x (L + 7) / 7) + SS - stock\_on\_hand - quantity on open purchase orders (status ordered). Floor at 0 and round up to whole sacks.
- Days of stock remaining = stock\_on\_hand divided by average predicted daily demand. When predicted demand is 0, the value is null and the UI displays "—".
- Accepting a recommendation updates reorder\_point only when an admin explicitly clicks accept. It is never automatic.
- Each recommendation shows the numbers it used (average demand, lead time, safety stock, stock on hand, open orders) so the logic can be explained to the panel.

### 7.4 Product classification

- ABC analysis sorts products by 90-day revenue descending. A applies while cumulative share before the product is below 80 percent, B while it is below 95 percent, and C otherwise. Products with zero revenue are C.
- Slow-moving flag: stock\_on\_hand is above 0 and there were no sales in the last 30 days.

### 7.5 Price and margin trend

- Chart the average purchase unit\_cost per product per month (from received purchase orders) against retail and wholesale prices.
- Gross margin percent = (selling price - latest unit\_cost) / selling price, shown for both price tiers.
- Alert when margin falls below an admin-set threshold, and when the latest unit\_cost rose more than an admin-set percent over the previous purchase. Defaults are 5 percent for both and must be adjusted with a real client.

### 7.6 DSS settings

Admin-editable settings: Z service level, forecast horizon, margin threshold, cost increase threshold. Stored in a settings table.

### 7.7 Simulated data

Provide a seeded generator (reproducible) that creates about 18 months of orders for several products and customers of both types. It should include a mild upward trend, seasonal bumps (for example the December holidays and periods before typhoons), random noise, and a few stockouts. Running the generator on an empty database must produce a demo-ready system.

## 8. Data model

Based on ERD v1. Items marked (+) are additions beyond the ERD that was shown.

- users: id PK, name, email (unique), phone (+), password\_hash, role (admin, staff, customer), is\_active (+), created\_at (+)
- customers: id PK, user\_id FK (unique), customer\_type (retailer, walk\_in), business\_name (nullable), address, wholesale\_approved (+, default false)
- products: id PK, name, variety, package\_kg (+), retail\_price, wholesale\_price, stock\_on\_hand, reorder\_point, lead\_time\_days (+, default 3), is\_active (+), image\_url (+)
- orders: id PK, customer\_id FK, staff\_id FK to users (+, nullable, set on confirmation), status, payment\_method, delivery\_type (delivery, pickup), delivery\_address (+), delivery\_fee (+), total, created\_at, updated\_at (+)
- order\_items: id PK, order\_id FK, product\_id FK, qty, unit\_price
- order\_status\_history (+): id PK, order\_id FK, from\_status, to\_status, changed\_by FK to users, note, changed\_at
- payments (+): id PK, order\_id FK, method, amount, reference\_no, proof\_image\_url, status (pending, verified, rejected), verified\_by FK to users, paid\_at, created\_at
- suppliers: id PK, name, contact\_no, address
- purchase\_orders: id PK, supplier\_id FK, created\_by FK to users (+), status (draft, ordered, received, cancelled), total\_cost (+), payment\_status (+, unpaid or paid), ordered\_at, received\_at
- po\_items: id PK, po\_id FK, product\_id FK, qty, unit\_cost
- stock\_movements: id PK, product\_id FK, type (purchase\_receipt, sale, order\_cancelled, adjustment), qty (signed integer), reference\_type (+, order, purchase\_order or manual), reference\_id (+), reason (+, nullable), created\_by (+, FK to users), created\_at
- forecasts: id PK, product\_id FK, period (week start date), predicted\_qty, method (+), wape (+), generated\_at
- notifications (+): id PK, user\_id FK, title, body, is\_read, created\_at
- settings (+): key PK, value. The flat delivery fee is stored here and defaults to 0.

Change from the earlier ERD note: stock movement type no longer uses in and out. The sign of qty gives the direction and type gives the reason. stock\_on\_hand must always equal the sum of qty for that product.

Constraints and indexes:

- stock\_on\_hand >= 0 (check constraint). qty > 0 on order\_items and po\_items.
- Foreign keys on every FK column. No hard deletes on rows that are referenced.
- Indexes: orders(created\_at), order\_items(product\_id), stock\_movements(product\_id, created\_at), forecasts(product\_id, generated\_at).

## 9. API outline (REST, JSON, prefix /api/v1)

- Auth: POST /auth/register, POST /auth/login, GET /auth/me
- Users (admin): GET/POST/PATCH /users, PATCH /customers/:id/approve-wholesale
- Products: GET /products, GET /products/:id, POST /products, PATCH /products/:id (staff, admin)
- Orders: POST /orders, GET /orders, GET /orders/:id, PATCH /orders/:id/status, POST /orders/:id/payments, PATCH /payments/:id/verify, GET /payments/:id/proof
- Inventory: GET /inventory, GET /inventory/movements, POST /inventory/adjustments
- Suppliers and purchase orders: CRUD /suppliers, CRUD /purchase-orders, POST /purchase-orders/:id/receive
- DSS: POST /dss/run, GET /dss/forecasts, GET /dss/reorder-recommendations, POST /dss/reorder-recommendations/:productId/accept, GET /dss/abc, GET /dss/price-trends, GET/PATCH /dss/settings
- Reports: GET /reports/sales, /reports/inventory-valuation, /reports/purchases, /reports/dashboard
- Notifications: GET /notifications, PATCH /notifications/:id/read

## 10. Implementation phases and acceptance criteria

1. Phase 0, setup: repository, environment config, PostgreSQL database, TypeORM up/down migrations, seed script, GitHub Actions CI, linting, and README.
2. Phase 1, core: authentication, roles, products, inventory ledger. Acceptance: stock changes only through movements, stock never negative, tests pass.
3. Phase 2, orders: ordering, payments, status flow, notifications. Acceptance: a full order from placement to completion works, cancellation restores stock, a concurrency test shows no overselling.
4. Phase 3, procurement: suppliers, purchase orders, receiving, awaiting\_stock re-check.
5. Phase 4, DSS forecasting: simulated data generator, demand aggregation, forecast methods, and forecast dashboards. Acceptance: results are reproducible with the same seed, and unit tests check the formulas against hand-computed examples.
6. Phase 5, DSS recommendations and analytics: reorder recommendations, ABC, price trends, margin alerts, and DSS settings. Acceptance: results are reproducible with the same seed, and unit tests check the formulas against hand-computed examples.
7. Phase 6, web admin and staff dashboard: inventory, procurement, orders, reports, DSS screens, notifications, and user management.
8. Phase 7, web storefront: responsive customer catalog, cart, checkout, order tracking, history, reorder, notifications, and account pages.
9. Phase 8, mobile: Expo customer app with all customer features.
10. Phase 9, finish: reports, invoice, security hardening, documentation, and user acceptance testing.

Every phase ends with passing tests, reversible migrations and an updated README.

## 11. Instructions for the implementer

- Treat this document as the source of truth. When something is ambiguous, choose the simplest reasonable option and record it in docs/DECISIONS.md.
- Do not add features outside the scope. Do not change the schema without updating this document.
- Keep business rules in the service layer, not in controllers or the UI.
- Write tests for pricing tiers, stock deduction and restoration, status transitions, the forecasting methods and the reorder formulas.
- Seed demo accounts: one admin, one staff, one approved retailer, one walk-in customer.
- Never commit secrets.

## 12. Open decisions for the team

- Credit terms (utang) for retailers: common in rice trading, excluded from v1. Decide with a client.
- Real client confirmation of delivery fee and operational settings.
- Partial receiving of purchase orders.
- Number of warehouses.
- Real sales data from an actual client to replace the simulated data.
