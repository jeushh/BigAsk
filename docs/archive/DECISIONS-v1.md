# Historical decisions — superseded by ../DECISIONS.md

This file is a historical, superseded, non-authoritative snapshot. Current approved implementation guidance is in [../../AGENTS.md](../../AGENTS.md), [../DECISIONS.md](../DECISIONS.md), [../SPEC.md](../SPEC.md), and [../DESIGN_GUIDE.md](../DESIGN_GUIDE.md). Preserve the decisions below only as historical context. Where older requirements remain relevant, consult the reconciled current documentation for their status.

Approved project decisions for the Rice Trading Platform. These decisions clarify or supersede ambiguous points in the system specification.

## Stack and repository

- The backend uses NestJS, TypeScript, TypeORM, PostgreSQL, REST, JWT, and TypeORM up/down migrations.
- PostgreSQL is the only supported database.
- The mobile app uses Expo with managed React Native.
- There is no shared package or monorepo tooling in v1.
- The web app uses `@fontsource` packages. Mobile bundles the font files.

## Specification fixes

- The product update endpoint is `PATCH /products/:id`.
- `placed` is an order-placement event, not a stored order status.

## Delivery

- Delivery uses a flat fee stored in settings, defaulting to 0.
- The current fee is copied to `orders.delivery_fee` when an order is placed and included in the order total.
- There is no delivery coverage check in v1.

## Payment proof

- Payment proofs are stored on server disk under `uploads/`.
- `uploads/` is gitignored.
- Proof files are JPG, PNG, or WebP and have a maximum size of 5 MB.
- Files are accessed only through an authenticated endpoint.
- Storage is accessed through an interface so the implementation can change later.

## Forecasting and DSS

- With fewer than 8 weeks of history, use a simple average and mark confidence low.
- With all-zero history, forecast 0 and set WAPE to null.
- If no forecast exists, the UI displays `No forecast yet`.
- Days of stock left is null, displayed as `—`, when predicted demand is 0.
- ABC analysis sorts by 90-day revenue descending. A applies while cumulative share before the product is below 80%; B while it is below 95%; otherwise C. Zero-revenue products are C.

## Inventory and procurement

- Products without a received cost appear as `No cost data`, are excluded from inventory valuation totals, and produce a warning.
- Purchase orders do not gain a received-quantity field. Stock movements are the receipt record.

## Notifications

- Notifications are in-app only in v1.
- The web polls every 30 seconds.
- Mobile refreshes notifications when opened and on pull-to-refresh.
- Push notifications are out of scope for v1.
