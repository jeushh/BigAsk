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

- The main agent is Team Lead and Integration Coordinator: own the task queue, priority, dependencies, integration, verification, and final report. Each task records an ID, objective, assignee, priority, dependencies, authorized files, acceptance criteria, status, and review requirement. Use queued, ready, in progress, blocked, under review, fix required, remediation in progress, retesting, and verified states. Schedule independent ready work only; use batches when runtime capacity or resources require it. Do not assume agents can message each other directly; route handoffs through the coordinator.
- The configured roles are `backend_engineer`, `frontend_engineer`, `mobile_engineer`, `qa_testing`, `quality_security`, and `remediation_engineer`. Configuration does not prove runtime discovery, invocation, or concurrency. Verify the exposed roles and actual capacity before relying on them. Do not substitute a generic role and claim custom-role discovery. Keep simple work with the main agent; if delegation is unavailable, cover work in separate phases and report that execution mode. Main-agent self-review is not independent review. Do not delegate nested work.
- Before write assignments, give each agent exclusive file or module ownership and identify shared contracts and dependencies. QA owns assigned test files and does not modify production code. Security review is read-only. Shared migrations, routes, contracts, configuration, and dependency manifests require coordinated ownership. Transfer ownership only by explicit handoff. Findings do not authorize fixes or scope expansion; instructions do not replace runtime permission enforcement.
- A remediation task requires a structured defect report and coordinator assignment. Confirm evidence and root cause, check ownership, make the smallest assigned fix, add focused regression coverage where assigned, then return it for independent retest. Reports include finding ID, title, severity, files, evidence, reproduction, expected and actual behavior, impact, recommendation, and confirmation status. Separate suspected risks from confirmed defects. Critical findings pause affected and dependent work and block integration; unrelated safe work may continue for non-critical findings. Escalate architecture or business-rule conflicts. After two failed independent retests, escalate instead of repeating speculative fixes. No self-approval of security fixes.
- QA and Security may review stable completed portions while unrelated work continues, but must not treat actively changing files as final. Avoid duplicate exploration, unchanged-code review, repeated documentation queries, and redundant full suites. On this 8 GB Intel MacBook Air, sequence heavy builds and database suites. Do not use CodeRabbit, create branches or pull requests, or commit or push.
- Before unfamiliar or version-sensitive framework work, inspect installed versions, use Context7 for a focused generic query when materially useful, compare the returned docs version with installed dependencies, and verify actual behavior. Share the library ID, installed and docs versions, API guidance, compatibility notes, and implications through the coordinator. If direct access is unavailable, the coordinator may relay results and must label them as relayed. Never send private source, credentials, personal records, or sensitive business data. Preserve the working registration.
- Use Serena only for focused, read-only symbol discovery, references, relationships, and dependencies. Do not use it to edit, cross ownership boundaries, or access secrets. If unavailable to an agent, use targeted source inspection and report the fallback. Preserve its registration.
- Do not make unauthorized architectural changes. Historical files under `docs/archive` are non-authoritative. ChatGPT handles architecture decisions and task planning; Codex implements approved tasks; Dot performs read-only background monitoring.
