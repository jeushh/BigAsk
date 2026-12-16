# Rice Trading Platform

A web-based integrated management platform for a rice trading business in Cavite, Philippines.

The system includes an admin and staff dashboard, customer storefront, Expo customer mobile app, inventory and procurement management, e-commerce ordering, and a decision support system for demand forecasting and reorder recommendations. DSS demo data is simulated and is labeled as simulated throughout the application and documentation.

## Tech stack

- API: Node.js, TypeScript, NestJS, REST, JWT, TypeORM
- Database: PostgreSQL
- Web: React, Tailwind CSS, shadcn/ui
- Mobile: Expo managed React Native
- Testing: Jest unit tests and API integration tests
- Fonts: `@fontsource` packages on web; bundled font files on mobile
- Timezone: UTC storage, Asia/Manila display
- Currency: Philippine peso using decimal-safe values

There is no shared package or monorepo tooling in v1.

## Repository structure

- `api/` — REST API, business rules, migrations, seeds, and tests
- `web/` — admin dashboard, staff dashboard, and customer storefront
- `mobile/` — Expo customer mobile application
- `docs/` — specification, design guide, and implementation decisions

## Prerequisites

- Node.js LTS
- npm
- PostgreSQL
- Expo development tooling for mobile development

## Setup

Clone the repository:

```sh
git clone https://github.com/jeushh/BigAsk.git
cd BigAsk
```

Install dependencies in each package:

```sh
cd api && npm install
cd ../web && npm install
cd ../mobile && npm install
```

Create the API environment file:

```sh
cd ../api
cp .env.example .env
```

Configure the PostgreSQL connection and other local settings in `.env`. Run the TypeORM migrations and seed demo data:

```sh
npm run db:migrate
npm run db:seed
```

The seed command creates demo accounts and reproducible simulated data. Never use real customer data in the demo seed.

## Running locally

Run the API, web app, and mobile app in separate terminals:

```sh
cd api && npm run dev
cd web && npm run dev
cd mobile && npm run start
```

## Quality checks

Run these commands in each package:

```sh
npm run lint
npm run typecheck
npm test
```

The API also supports:

```sh
npm run db:migrate
npm run db:seed
```

## Database backup

```sh
pg_dump "$DATABASE_URL" > backup.sql
psql "$DATABASE_URL" < backup.sql
```

Store backups securely. Never commit database dumps containing real customer data.

## Development rules

- Never store money as floating-point values.
- Prices are computed on the server.
- Stock changes only through transactional stock movements.
- Order status transitions follow `docs/SPEC.md`.
- DSS recommendations require explicit human acceptance.
- Payment proofs are stored under gitignored `uploads/` and served only through authenticated endpoints.
- Never commit secrets or real customer data.
- Follow `AGENTS.md`, `docs/SPEC.md`, `docs/DESIGN_GUIDE.md`, and `docs/DECISIONS.md`.
