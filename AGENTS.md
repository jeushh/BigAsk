# AGENTS.md

Shared instructions for every agent and developer working on RiceFlow. Keep this file short.

## Project

RiceFlow is a multi-tenant platform for independent Cavite rice traders, with private seller workspaces and a shared customer marketplace. Read `docs/DECISIONS.md`, `docs/SPEC.md`, `docs/DESIGN_GUIDE.md`, and the relevant RF task in `docs/ISSUES.md` before changing project files.

## Approved direction

- Option C is selected: each seller has private business data; buyers may check out across multiple sellers, creating independent seller orders with all-or-nothing initial stock reservation.
- The approved stack is PHP/Laravel, PostgreSQL, Inertia.js, React/TypeScript, Tailwind CSS, shadcn/ui, Flutter/Dart, Sanctum, and a versioned REST API in a modular monolith. No Supabase or unapproved microservices.
- The checkout includes application files. Describe their implementation status only after inspecting the relevant files and checks.
- Follow the eight owner-approved decision groups in `docs/DECISIONS.md`. Preserve historical requirements and keep the remaining technical details unresolved until decided.

## Rules

- Enforce an active business membership, role, and permission on every private seller operation. Buyer operations use separate buyer-ownership checks. Platform reviewer operations require an explicit reviewer permission; neither buyer status nor platform review permission grants seller access.
- Public marketplace reads expose approved fields from active sellers and published listings only. Never expose exact stock, costs, private notes, or forecasts.
- Preserve existing work. Report conflicts before changing behavior. Treat proposals in `docs/DECISIONS.md` as unresolved until recorded as decisions.
- Explicitly approved decisions in `docs/DECISIONS.md` supersede only the identified conflicting historical instructions in `docs/ISSUES.md` about single-seller checkout, mixed-cart rejection, and no reservation while pending. This does not override unrelated mandatory requirements in the task sheet or other approved project documentation.
- Store quantities as integer grams and finalized money as integer centavos using PostgreSQL `BIGINT`. Use exact decimal arithmetic for intermediate financial calculations, never binary floating point. Round half-up at approved transaction boundaries, whose exact locations still need specification.
- Preserve the prior authentication baseline: HTTPS, secure password hashing, and login rate limiting.
- Inventory uses a perpetual ledger and transactional balances. Orders reserve stock on successful submission. Fulfillment deducts physical and reserved stock. Keep inventory, orders, payments, sales, and receipts consistent, atomic, and idempotent when implemented.
- Enforce tenant isolation through Laravel Policies and PostgreSQL RLS. Application roles must not bypass RLS. Specify safe roles, transaction-local tenant context, pooled connection reuse, and background-job context before implementation.
- DSS advice is private to its seller, uses simulated data until supported by real evidence, and never changes records without a human action.
- Do not add application code, migrations, dependencies, or external writes unless the selected task authorizes them. Do not commit, push, or merge without explicit instruction.

## Completion report

Report changed paths, conflicts, current task status, checks actually performed, open decisions, and the next dependent task. Do not claim unperformed checks.

## Codex agent workflow

- The main agent owns task coordination, delegation, integration, verification, and the final report. ChatGPT handles architecture decisions and task planning. Codex implements owner-approved tasks. Dot performs read-only background monitoring.
- Keep simple tasks with the main agent. Use subagents only when delegation provides meaningful value, with no more than two concurrent subagents excluding the coordinator. Do not delegate nested work.
- Assign explicit, non-overlapping file ownership. Prefer sequential implementation and review when dependencies exist, and parallelize only independent work. The `implementation` agent handles bounded implementation. The `quality_security` agent performs targeted review and authorized testing. Review findings do not authorize fixes or scope expansion.
- Avoid duplicate exploration and repeated checks against unchanged code. Do not use CodeRabbit. Graphify and Context7 will be configured separately.
- Do not make unauthorized architectural changes, create branches or pull requests, or commit or push. Historical files under `docs/archive` are non-authoritative.
