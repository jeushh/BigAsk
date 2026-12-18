# RiceFlow backend and web

## Approved target architecture

The approved target is PHP/Laravel, PostgreSQL, Inertia.js, React/TypeScript, Tailwind CSS, shadcn/ui, Laravel Sanctum, and a versioned REST API in a multi-tenant modular monolith. See [the decision record](../docs/DECISIONS.md) and [the architecture notes](../docs/ARCHITECTURE.md). This describes the target and does not imply that all of it is implemented.

## Current implementation slice

This checkout contains a partial Laravel application with authenticated business-scoped catalog access, stock receipts, and whole-sack counter sales. The existing routes and schema use business-scoped records. The inspected implementation does not yet establish the approved multi-branch model, PostgreSQL RLS enforcement, or marketplace order and reservation lifecycle. Refer to [the current implementation observations](../docs/DECISIONS.md#existing-implementation-observations) before treating a path as complete. Migration-file presence is not RF-001 acceptance.

## Setup and checks

The repository-root README does not provide a complete local setup procedure. A Composer `setup` script is defined in `composer.json`. It installs PHP dependencies, creates `.env` from `.env.example` if absent, generates an application key, applies migrations with `--force`, installs JavaScript dependencies, and builds web assets. Review the script and configure an isolated PostgreSQL database before choosing to run it. Do not commit local environment files or secrets.

The Composer manifest declares the `setup`, `dev`, and `test` scripts and the Pint development dependency. The npm manifest declares the frontend build, type-check, and development scripts. The available commands are:

```sh
composer run-script setup
composer run-script dev
composer run-script test
vendor/bin/pint --test
npm ci
npm run typecheck
npm run build
```

GitHub Actions also declares backend checks against PostgreSQL. These commands were not run as part of recovered-file reconciliation, so no passing result is claimed. PostgreSQL is required for meaningful stock-locking verification. Check current dependency and environment prerequisites before running the setup script, which applies migrations.

Laravel and Inertia dependencies are recorded in `composer.json`. Frontend dependencies and scripts are recorded in `package.json`. Current API and data contracts remain subject to the approved documentation and unresolved decisions.
