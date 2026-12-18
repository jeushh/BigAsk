# Historical issue drafts — superseded by ../ROADMAP.md

This file is a historical, superseded, non-authoritative task draft. Current approved implementation guidance is in [../../AGENTS.md](../../AGENTS.md), [../DECISIONS.md](../DECISIONS.md), [../SPEC.md](../SPEC.md), and [../ROADMAP.md](../ROADMAP.md). Preserve the task text and requirement identifiers below for historical traceability only. Current approved canonical documentation governs implementation. Do not treat stale task instructions here as current behavior.

## 1. Phase 0: Set up repository, CI, database, and migrations

### Checklist

- [ ] Create package structure for `api/`, `web/`, and `mobile/`.
- [ ] Configure NestJS, TypeScript strict mode, TypeORM, PostgreSQL, and up/down migrations.
- [ ] Add environment configuration and `.env.example`.
- [ ] Add reproducible seed script and four demo accounts.
- [ ] Add npm lint, typecheck, and test scripts.
- [ ] Add GitHub Actions CI for install, lint, typecheck, tests, and API database checks.
- [ ] Keep uploads and secrets out of Git.

### Acceptance criteria

- [ ] Repository, environment config, database, migrations, seed script, linting, and README are available.
- [ ] Migrations support both up and down operations.
- [ ] Every phase ends with passing tests, reversible migrations, and an updated README.

## 2. Phase 1: Implement core API authentication, products, and inventory

### Checklist

- [ ] Implement authentication, roles, users, customer approval, and server-side authorization.
- [ ] Implement product CRUD and safe deactivation.
- [ ] Implement transactional stock movements and inventory ledger.
- [ ] Enforce decimal-safe PHP prices and non-negative stock.
- [ ] Add low-stock notifications and pagination.
- [ ] Add unit tests for pricing tiers, stock deduction, and restoration.

### Acceptance criteria

- [ ] Stock changes only through movements.
- [ ] Stock never becomes negative.
- [ ] Tests pass.

## 3. Phase 2A: Implement order placement and stock reservation

### Checklist

- [ ] Implement active-product browsing and customer price tiers.
- [ ] Implement cart and checkout for delivery or pickup.
- [ ] Apply the configured delivery fee and snapshot it on the order.
- [ ] Recompute prices and totals on the server.
- [ ] Create pending or awaiting-stock orders based on availability.
- [ ] Add row-locked stock deduction on confirmation.
- [ ] Add the competing-orders concurrency test.

### Acceptance criteria

- [ ] A full order from placement to completion works.
- [ ] A concurrency test shows no overselling.

## 4. Phase 2B: Implement payments, status transitions, and cancellation

### Checklist

- [ ] Implement payment records and COD, GCash, and bank-transfer flows.
- [ ] Validate JPG, PNG, and WebP payment proofs up to 5 MB.
- [ ] Store proofs behind the storage interface and authenticated endpoint.
- [ ] Implement the approved status transition table.
- [ ] Block non-COD preparation until payment is verified.
- [ ] Restore stock on eligible cancellation.
- [ ] Record every transition in order status history.
- [ ] Add status-transition, payment, and restoration tests.

### Acceptance criteria

- [ ] A full order from placement to completion works.
- [ ] Cancellation restores stock.
- [ ] Tests pass.

## 5. Phase 2C: Implement order history, reorder, receipts, and notifications

### Checklist

- [ ] Add customer order history and reorder action.
- [ ] Add in-app notification for each status change.
- [ ] Add authenticated notification listing and read state.
- [ ] Add printable invoice or receipt for each order.
- [ ] Define web polling at 30 seconds and mobile refresh on open/pull-to-refresh.

### Acceptance criteria

- [ ] A full order from placement to completion works.
- [ ] Tests pass.

## 6. Phase 3: Implement procurement and awaiting-stock re-check

### Checklist

- [ ] Implement supplier CRUD.
- [ ] Implement purchase orders and payment status.
- [ ] Implement draft, ordered, received, and cancelled transitions.
- [ ] Receive full purchase orders through purchase-receipt movements.
- [ ] Re-check awaiting-stock orders oldest first after receiving.
- [ ] Support draft purchase orders from low-stock alerts and DSS suggestions.

### Acceptance criteria

- [ ] Suppliers, purchase orders, receiving, and awaiting-stock re-check are implemented.
- [ ] Tests pass, migrations are reversible, and the README is updated.

## 7. Phase 4A: Implement simulated demand data and forecasting

### Checklist

- [ ] Build a reproducible generator for about 18 months of simulated orders.
- [ ] Include trend, seasonal bumps, noise, and stockouts.
- [ ] Aggregate weekly demand in Manila time, including awaiting-stock orders.
- [ ] Implement moving average, simple exponential smoothing, and Holt trend methods.
- [ ] Select methods using four-week holdout WAPE.
- [ ] Implement low-history, all-zero, and no-forecast edge cases.
- [ ] Add hand-computed forecast formula tests.

### Acceptance criteria

- [ ] Results are reproducible with the same seed.
- [ ] Unit tests check the formulas against hand-computed examples.

## 8. Phase 4B: Implement reorder recommendations

### Checklist

- [ ] Implement demand window, safety stock, reorder point, and suggested quantity formulas.
- [ ] Include open ordered purchase quantities.
- [ ] Return null days of stock when predicted demand is zero.
- [ ] Show the inputs used by every recommendation.
- [ ] Require explicit admin acceptance before changing reorder point.
- [ ] Add hand-computed reorder formula tests.

### Acceptance criteria

- [ ] Results are reproducible with the same seed.
- [ ] Unit tests check the formulas against hand-computed examples.

## 9. Phase 4C: Implement DSS analytics and dashboards

### Checklist

- [ ] Implement ABC classification using the approved boundary rules.
- [ ] Implement slow-moving flags.
- [ ] Implement purchase-cost, price, margin, and threshold alerts.
- [ ] Implement DSS settings.
- [ ] Implement forecast, recommendation, ABC, and price-trend screens.
- [ ] Show simulated-data labels on every DSS screen.

### Acceptance criteria

- [ ] Results are reproducible with the same seed.
- [ ] Unit tests check the formulas against hand-computed examples.

## 10. Phase 6: Build web admin and staff dashboard

### Checklist

- [ ] Implement dashboard metrics and low-stock views.
- [ ] Implement product, inventory, procurement, order, payment, and user screens.
- [ ] Implement reports with date filters and CSV export.
- [ ] Implement DSS screens and recommendation acceptance.
- [ ] Apply the design tokens, typography, accessibility, and responsive rules.
- [ ] Show simulated-data labels wherever generated data is displayed.

### Acceptance criteria

- [ ] The web admin and staff dashboard implements the planned management features.
- [ ] Reports, invoice, security hardening, documentation, and user acceptance testing are complete before the finish phase closes.

## 11. Phase 7: Build web customer storefront

### Checklist

- [ ] Implement responsive catalog, search, filters, and sack-tag product cards.
- [ ] Implement customer pricing, cart, one-page checkout, and delivery fee display.
- [ ] Implement payment-proof upload and order tracking.
- [ ] Implement order history, reorder, notifications, profile, and addresses.
- [ ] Apply the storefront design guide and mobile-first behavior.

### Acceptance criteria

- [ ] The storefront supports the customer features defined in the specification.
- [ ] Tests pass and the README is updated.

## 12. Phase 8: Build Expo customer mobile app

### Checklist

- [ ] Implement registration, login, catalog, cart, and checkout.
- [ ] Implement payment-proof upload, order tracking, history, and reorder.
- [ ] Implement notifications, profile, and addresses.
- [ ] Implement open and pull-to-refresh notification refresh.
- [ ] Apply bundled fonts, shared design tokens, 44px touch targets, and accessibility rules.

### Acceptance criteria

- [ ] The customer app includes all customer features.
- [ ] Tests pass and the README is updated.

## 13. Phase 9: Finish security, documentation, reports, invoices, and UAT

### Checklist

- [ ] Complete the report endpoints and CSV exports not delivered in the dashboard issue.
- [ ] Complete printable invoices or receipts not delivered in the order issue.
- [ ] Complete security hardening, rate limiting, validation, and secret checks.
- [ ] Complete documentation and user acceptance testing.
- [ ] Run all CI checks and package tests.

### Acceptance criteria

- [ ] Reports, invoice, security hardening, documentation, and user acceptance testing are complete.
- [ ] Every phase ends with passing tests, reversible migrations, and an updated README.
