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
- The five configured custom roles are `backend_engineer`, `frontend_engineer`, `mobile_engineer`, `quality_security`, and `qa_testing`. Configuration does not guarantee that roles are discoverable or executable in a session, or determine the runtime's child-agent capacity. Use only exposed roles with suitable capabilities, respect the observed concurrency limit, and use bounded batches only when supported and useful. Do not spawn agents solely because definitions exist or assume generic presets are equivalent.
- Keep simple tasks with the main agent. When delegation is unavailable or unsuitable, the main agent may cover the five logical responsibilities in separate work phases. Report the actual execution mode. Main-agent self-review is not independent review, and unavailable independent review must be reported. Do not delegate nested work. The configured target of five concurrent child agents is not a runtime guarantee, and `max_depth` may not enforce nesting restrictions in every orchestration mode.
- Assign explicit, non-overlapping file ownership before delegation. Backend, web frontend, and mobile engineers own assigned implementation files. QA owns assigned test files and does not modify production code. The security reviewer is read-only. Coordinate shared contracts and overlapping paths sequentially. Findings do not authorize fixes or scope expansion. Instructions do not replace runtime permission enforcement.
- Avoid duplicate exploration and repeated checks against unchanged code. Do not use CodeRabbit in the development workflow. Keep resource use suitable for an 8 GB Intel MacBook Air by preferring focused inspection and tests, sequential heavy operations, and avoiding duplicate builds or reviews.
- Serena is optional code intelligence for focused symbol discovery, navigation, reference lookup, and dependency inspection. Use it only when exposed and relevant. Preserve its read-only project policy, do not use it to modify files or access secrets, and continue with scoped repository inspection when unavailable. Do not troubleshoot or repeatedly smoke-test Serena during unrelated work, or change its registration.
- Context7 is the preferred optional source for focused, version-sensitive framework and library documentation when uncertainty materially affects implementation. Resolve the library and query the specific topic, then compare retrieved docs with installed dependency versions. Report version limitations and use verified compatible sources when an exact version is unavailable. Send generic technical queries only, never private code, secrets, environment contents, credentials, customer data, or confidential business information. If unavailable, use official docs or report the blocker. Do not query it for every trivial operation, troubleshoot it during unrelated work, or change its registration or OAuth state.
- Do not make unauthorized architectural changes, create branches or pull requests, or commit or push. Historical files under `docs/archive` are non-authoritative.
