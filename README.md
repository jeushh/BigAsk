# RiceFlow Option C

**Development of a Web-Based Integrated Management Platform for Rice Trading with DSS and Mobile Application in Cavite**

RiceFlow serves independent rice traders through private business workspaces and a shared marketplace. Each seller controls its own staff, products, stock, counter sales, orders, reports, and decision support. Buyers compare published offers across approved stores, select one seller per checkout, and track only their own orders.

## Project status

This checkout is currently a documentation and planning baseline. It has no `api/`, `web/`, `mobile/`, application package manifests, migrations, or runnable server. The Phase 0 ZIP supplied for planning contains a static HTML prototype and a SQL design sketch; it is not part of this checkout's implementation and does not establish RF-001 completion.

## Selected technology direction

- PHP and PostgreSQL
- Tailwind CSS and shadcn/ui for the web interface
- Flutter and Dart for the buyer mobile app
- No Supabase

The specific PHP framework and web integration are not confirmed. Laravel, Inertia, React/TypeScript, and Sanctum are proposals documented in [DECISIONS.md](docs/DECISIONS.md). Do not use them as settled implementation requirements until the team confirms their compatibility and ownership.

## Read and work

1. Read [the decision record](docs/DECISIONS.md) and [system specification](docs/SPEC.md).
2. Check [architecture](docs/ARCHITECTURE.md), [database](docs/DATABASE.md), [API](docs/API.md), [business rules](docs/BUSINESS_RULES.md), and [DSS](docs/DSS.md) for proposals and open decisions.
3. Follow the selected task and prerequisites in [ISSUES.md](docs/ISSUES.md) and [ROADMAP.md](docs/ROADMAP.md).

No setup or test commands are available yet. RF-001 must establish the actual framework, repository layout, environment variables, database connection, health endpoint, and runnable checks before this README can document them.

All example businesses, buyers, quantities, prices, sales, and forecasts are synthetic. Label simulated data in the application and project documents; do not present it as field evidence or measured forecast accuracy.
