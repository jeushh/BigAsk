# AGENTS.md

Shared instructions for every agent and developer working on RiceFlow. Keep this file short.

## Project

RiceFlow is a multi-tenant platform for independent Cavite rice traders, with private seller workspaces and a shared customer marketplace. Read `docs/DECISIONS.md`, `docs/SPEC.md`, `docs/DESIGN_GUIDE.md`, and the relevant RF task in `docs/ISSUES.md` before changing project files.

## Approved direction

- Option C is selected: each seller has private business data; buyers compare public offers and order from one selected seller.
- The selected technology direction is PHP, PostgreSQL, Tailwind CSS, shadcn/ui, and Flutter/Dart. No Supabase.
- Laravel, Inertia, React/TypeScript, and Sanctum remain proposals until confirmed. Do not describe them as implemented or approved.
- This checkout currently has planning documents only. Do not claim application code, migrations, or setup scripts exist unless the repository shows them.

## Rules

- Enforce an active business membership, role, and permission on every private seller operation. Buyer operations use separate buyer-ownership checks. Platform reviewer operations require an explicit reviewer permission; neither buyer status nor platform review permission grants seller access.
- Public marketplace reads expose approved fields from active sellers and published listings only. Never expose exact stock, costs, private notes, or forecasts.
- Preserve existing work. Report conflicts before changing behavior. Treat proposals in `docs/DECISIONS.md` as unresolved until recorded as decisions.
- Keep quantities and money exact. Never use binary floating point for financial values. The storage unit and rounding rule still need a decision.
- Preserve the prior authentication baseline: HTTPS, secure password hashing, and login rate limiting.
- Inventory, orders, holds, sales, and receipts must be consistent and transactional when implemented. Use a single approved stock model; do not mix confirmation-time deduction with confirmation-time holds.
- DSS advice is private to its seller, uses simulated data until supported by real evidence, and never changes records without a human action.
- Do not add application code, migrations, dependencies, or external writes unless the selected task authorizes them. Do not commit, push, or merge without explicit instruction.

## Completion report

Report changed paths, conflicts, current task status, checks actually performed, open decisions, and the next dependent task. Do not claim unperformed checks.
