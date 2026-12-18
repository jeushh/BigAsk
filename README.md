# RiceFlow Option C

**Development of a Web-Based Integrated Management Platform for Rice Trading with DSS and Mobile Application in Cavite**

RiceFlow serves independent rice traders through private business workspaces and a shared marketplace. Each seller controls its own staff, products, stock, counter sales, orders, reports, and decision support. Buyers compare published offers across active stores, may check out across sellers with each seller receiving an independent order, and track only their own orders.

## Project status

This checkout contains Laravel backend files, PostgreSQL-oriented migrations, a Flutter client, a GitHub Actions workflow, and planning documentation. Their presence does not by itself establish that RF-001 is complete or that the application passes its checks. Consult [TESTING.md](docs/TESTING.md) for evidence status. Do not use or expose secrets from local environment files.

## Selected technology direction

- PHP with Laravel, PostgreSQL, Inertia.js, React/TypeScript, Tailwind CSS, and shadcn/ui for web; Flutter and Dart for mobile; Laravel Sanctum and a versioned REST API in a multi-tenant modular monolith.
- Supabase is excluded. Do not introduce microservices without explicit approval.

## Read and work

1. Read [the decision record](docs/DECISIONS.md) and [system specification](docs/SPEC.md).
2. Check [architecture](docs/ARCHITECTURE.md), [database](docs/DATABASE.md), [API](docs/API.md), [business rules](docs/BUSINESS_RULES.md), and [DSS](docs/DSS.md) for approved decisions and remaining technical details.
3. Follow the selected task and prerequisites in [ISSUES.md](docs/ISSUES.md) and [ROADMAP.md](docs/ROADMAP.md). `ISSUES.md` is a historical task sheet and includes identified superseded checkout and reservation instructions. Follow the approved decisions in [DECISIONS.md](docs/DECISIONS.md) for those conflicts while preserving unrelated mandatory requirements.

The repository contains setup and test commands in its package manifests and CI workflow. They were not run as part of the documentation reconciliation. Use the relevant package README and actual local configuration for execution details. RF-001 completion still requires reproducible acceptance evidence, including the selected foundation, PostgreSQL connectivity, and successful checks.

All example businesses, buyers, quantities, prices, sales, and forecasts are synthetic. Label simulated data in the application and project documents; do not present it as field evidence or measured forecast accuracy.
