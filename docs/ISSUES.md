# RiceFlow · Codex task sheet

**Option C · Integrated management + marketplace**
18 December 2026 · Thesis A · jeushh/BigAsk

## Start with RF-000R

Tablan, use the current BigAsk checkout. Paste the prompt below into Codex with this task sheet attached or pasted as context. Keep one task in progress per developer. Review the proposed changes before preparing a PR.

```text
RF-000R | Align RiceFlow documentation with Option C. Documentation only.

Read AGENTS.md, README.md and the relevant docs in jeushh/BigAsk. Check current branch, existing implementations and any RF-001 work. Preserve unrelated work. Record conflicts before editing. Treat the following explicit decisions as superseding the previous single-business, NestJS and Expo direction.

RiceFlow serves multiple independent Cavite rice traders now. Each seller has a private web workspace for its own staff, products, suppliers, stock, counter sales, orders, reports and DSS. A shared marketplace lets Flutter buyers compare published offers across approved stores, choose a seller and track their own orders. No private cross-store data. Use PHP, PostgreSQL, Tailwind CSS, shadcn/ui and Flutter/Dart. No Supabase. Mark Laravel, Inertia, React/TypeScript and Sanctum as proposed if unconfirmed.

Update README.md, AGENTS.md, docs/SPEC.md, docs/DECISIONS.md, docs/DESIGN_GUIDE.md and docs/ISSUES.md. Align any supporting architecture, database, API, testing and roadmap docs. Include a role matrix, tenant boundaries, seller approval, buyer journey, stock flow, per-store DSS, diagrams and the RF-001 to RF-018 backlog including optional RF-001A. Retain earlier issue references in a crosswalk. Preserve useful prior details.

Label manual seller review, one seller per checkout, pay on pickup and a separate stock hold at confirmation as proposals. Flag conflicts with existing delivery, wholesale, proof of payment, statuses, money storage, stock deduction and weekly forecasting rules. Do not silently resolve them. Include a two-store acceptance scenario and the proposed 65-point mock milestone. Identify decisions needed before each dependent task.

For the proposed hold model, compare Jasmine at A (₱62/kg) and B (₱65/kg). Start A at 250 kg and B at 150 kg. Confirm a 50 kg order at A, sell 12 kg at its counter, then collect once. A ends at 188 kg and ₱3,844 in sales. Cancel instead in a fresh run for 238 kg and ₱744. B stays at 150 kg and ₱0. Block mixed carts and access to another buyer’s order.

Use the attached task sheet for dependencies. Proposed mock points are access 10, seller onboarding 10, stock 15, counter sales 10, Flutter marketplace 10 and per-store DSS 10. These weights need adviser confirmation.

Return changed files, conflicts, existing RF-001 status, open decisions, proposed next task and a PR summary. No application code, migrations, installs, remote writes, PR creation or merge. Stop after RF-000R.
```

## Delivery sequence

| Stage | Work | Evidence |
|---|---|---|
| Weeks 1–2 | RF-000R, 001, optional 001A | Agreed rules and runnable foundation |
| Weeks 3–4 | RF-002 through 006 | Two approved sellers, separate accounts and roles |
| Weeks 5–6 | RF-007, 008, 010 and 011 | Published offers, receipts, cashier sale and API examples |
| Weeks 7–8 | RF-012 and 013 | A Flutter order reaches its chosen store |
| Weeks 9–10 | RF-014 and 016 | Explained DSS and isolation evidence |
| Weeks 11–12 | RF-017 and 018 | Joint rehearsal and defense evidence |
| As capacity allows | RF-009 and 015 | Supplier workflow, reports and alerts |

Treat numbering as stable identifiers. Follow prerequisites for scheduling. Mendoza can sketch screens and use marked fixtures while Tablan builds the API. Keep RF-009 and RF-015 outside the proposed 65-point milestone. Revisit RF-016 when either lands.

## How to use the remaining task prompts

Copy this shared instruction and one task block. Confirm unresolved design choices before the affected implementation. Split RF-013 across small reviews if necessary. The owner coordinates and verifies the work.

```text
Work only on the selected RiceFlow task in jeushh/BigAsk. Follow the current approved AGENTS.md and docs. Inspect existing work first. Reuse what works and report genuine conflicts. Respect the PHP/PostgreSQL, Tailwind/shadcn and Flutter/Dart stack. No Supabase. Enforce seller separation and buyer ownership on the server. Use simulated data only. Protect secrets. Keep the diff focused. Report changed paths, acceptance evidence, checks actually performed, skipped checks and remaining risks. Provide a PR summary for Tablan. No external writes, issue creation, push or merge.
```

## RF-001 · Application foundation

**Lead** Tablan
**Requires** RF-000R

```text
RF-001 | Application foundation
Inspect existing work first. Reuse completed setup. Scaffold only the approved PHP web/API foundation, PostgreSQL configuration, Tailwind and shadcn/ui. Agree the Flutter folder and API base URL with Mendoza. Document actual local commands and example variables without secrets. Restore CI coverage from the earlier Phase 0 issue: configure GitHub Actions to install dependencies and run the checks for packages that exist. Keep unconfirmed framework and package commands conditional on the RF-001 stack decision.

Acceptance evidence
From a clean checkout, show the welcome page and a safe health response, and document a working PostgreSQL connection. Record missing tools. The CI workflow must run on pull requests and branch pushes, install the selected toolchains and dependencies, run configured formatting/lint/static analysis and tests (including type checks where applicable), and perform PostgreSQL migration up/down or equivalent database checks. A CI run is complete only when its workflow URL and commit show success; do not claim CI passed from configuration alone.
```

## RF-001A · Optional review setup

**Lead** Tablan
**Requires** RF-001

```text
RF-001A | Optional review setup
Inspect existing CodeRabbit integration. If requested, draft minimal repository review guidance covering tenancy, stock safety, financial precision and the Flutter API. Keep useful defaults. Leave account installation and permissions to Tablan.

Acceptance evidence
Explain the review coverage and manual verification steps. Skip configuration edits if current settings already cover this.
```

## RF-002 · Business ownership in PostgreSQL

**Lead** Tablan
**Requires** RF-001

```text
RF-002 | Business ownership in PostgreSQL
Model identities, businesses, memberships and unique seller handles. Separate global platform privileges from seller roles. Prepare two simulated businesses, distinct owners, a cashier, and two customers. Establish a pattern for business-scoped keys, queries and migrations.

Acceptance evidence
Demonstrate unique membership per user and business, valid membership across two businesses and rejection of mismatched parent records wherever scoped relationships exist. Preserve existing rows.
```

## RF-003 · Authentication and access

**Lead** Tablan
**Requires** RF-002

```text
RF-003 | Authentication and access
Implement web sign-in, mobile authentication, logout, revocation and policy checks. Retain HTTPS, secure password hashing (Argon2id or bcrypt), and login rate limiting. A buyer account alone has no merchant privileges. Resolve active business membership for seller operations; use buyer ownership checks for buyer orders and explicit platform reviewer permission for review operations. Prevent callers from granting themselves staff or platform roles.

Acceptance evidence
Record outcomes for anonymous, buyer, authorized staff, wrong business, revoked member, and unauthorized/authorized platform reviewer requests. Show a buyer can read their own order but not another buyer's order. Include a direct URL or API attempt. Demonstrate HTTPS configuration, the selected secure password hasher, and login rate limiting without exposing credentials.
```

## RF-004 · Platform administration

**Lead** Tablan
**Requires** RF-003

```text
RF-004 | Platform administration
Build a restricted application review queue with synthetic pending records. Require explicit platform reviewer permission, separate from seller membership. Record the reviewer, time, reason and transitions for approval, rejection and suspension. Make activation state available to the publication policy.

Acceptance evidence
Show an authorized reviewer decision and a forbidden seller self-approval. A reviewer without seller membership cannot inspect private sales, supplier costs or forecasts.
```

## RF-005 · Seller registration

**Lead** Tablan + Mendoza
**Requires** RF-004

```text
RF-005 | Seller registration
Build the seller application flow, validation and status screen. Approval creates or activates the business and its owner membership atomically. Avoid duplicate business creation on retry.

Acceptance evidence
Submit two applications, reject one and approve one. Replaying approval leaves one business and one owner membership. The rejected application cannot publish.
```

## RF-006 · Private workspace and staff

**Lead** Tablan + Mendoza
**Requires** RF-005

```text
RF-006 | Private workspace and staff
Build the active business selector and owner-managed staff roles. Support cashier and inventory access, revocation and a visible store label. Scope invitations to one business and protect the last active owner.

Acceptance evidence
Show different rights for the same person in A and B. Switching stores clears stale data. Revocation blocks subsequent access even through a saved link.
```

## RF-007 · Products and public listings

**Lead** Tablan + Mendoza
**Requires** RF-006

```text
RF-007 | Products and public listings
Separate private products from published offers. Include variety, grade where known, price per kg, pack weight, municipality, store and publication state. Normalize comparisons by unit. Agree on a small sample JSON response with Mendoza.

Acceptance evidence
Both businesses can use the same SKU. Publish Jasmine at ₱62/kg and ₱65/kg. Hide a listing or suspend the seller and verify it disappears from public queries. Do not return exact balances or costs.
```

## RF-008 · Stock receipts and holds

**Lead** Tablan
**Requires** RF-007

```text
RF-008 | Stock receipts and holds
Build the shared inventory service, opening receipts, adjustments with reasons, holds and releases under the approved stock model. Validate all lines and lock rows in a stable order. Persist ledger, balance and request identity in one transaction.

Acceptance evidence
Receive 250 kg at A and 150 kg at B. A 50 kg hold leaves 200 kg available at A. A second request for the same last sack must fail when one reservation wins. Check rollback and retries.
```

## RF-009 · Suppliers and purchasing

**Lead** Tablan
**Requires** RF-008

```text
RF-009 | Suppliers and purchasing
Extend the receipt service with tenant-owned suppliers and purchase orders. Record receipts against the correct purchase. Keep quoted, inbound and received quantities distinct. Expose only eligible incoming shipments to the DSS.

Acceptance evidence
An open purchase does not raise on-hand stock. Posting the same receipt twice adds stock once. A supplier belonging to B cannot be assigned to A.
```

## RF-010 · Counter sales

**Lead** Tablan + Mendoza
**Requires** RF-008

```text
RF-010 | Counter sales
Implement cashier checkout using the inventory service. Recompute prices server-side, snapshot unit prices and pack weights, issue an itemized receipt and forbid overselling held units.

Acceptance evidence
With 250 kg on hand and 50 kg held, a 12 kg sale at ₱62/kg records ₱744. Balances become 238 on hand, 50 held and 188 available. Replay creates no second sale.
```

## RF-011 · Marketplace API and order contract

**Lead** Tablan
**Requires** RF-007, RF-008

```text
RF-011 | Marketplace API and order contract
Implement paginated, filtered store and listing reads with an explicit public field list. Agree with Mendoza on versioned request, response and error examples for order placement, status and cancellation. Leave order writes for RF-013.

Acceptance evidence
Return two comparable offers. Check hidden, suspended and unavailable cases. Include retry keys, changed prices and mixed seller errors in the contract.
```

## RF-012 · Flutter marketplace

**Lead** Mendoza
**Requires** RF-011

```text
RF-012 | Flutter marketplace
Build store discovery, search by variety and municipality, comparable prices per kg, pack details and selected store. Show loading, unavailable, empty, offline and retry states. Keep the chosen seller visible.

Acceptance evidence
On a phone or emulator, compare Jasmine at A and B. Select A, refresh, and show that a hidden offer cannot be selected. Label any fixture-based previews.
```

## RF-013 · Marketplace checkout and fulfillment

**Lead** Tablan + Mendoza
**Requires** RF-010, RF-011, RF-012

```text
RF-013 | Marketplace checkout and fulfillment
Deliver three reviewable pieces in order. First implement single-seller order creation and buyer-owned history. Next add the Flutter cart with explicit replace-or-keep choice and status tracking. Finally add seller confirmation, cancellation and paid pickup through the same stock service. Require an active seller, validate listing ownership and price under lock, save immutable snapshots and record every transition.

Acceptance evidence
Reject mixed carts and stale prices without side effects. Only A sees the incoming order. Pending holds nothing. Confirm 50 kg, sell 12 kg, collect once and replay. A ends at 188 kg, B stays 150 kg. Repeat with cancellation and expect A at 238 kg.
```

## RF-014 · Per-business DSS

**Lead** Tablan + Chavez
**Requires** RF-010, RF-013

```text
RF-014 | Per-business DSS
Use only the approved method and horizon, per business and variety. Show dated inputs, units, demand, supply, buffer, lead time, sack rounding and rationale. Use zero inbound in the demo if purchasing is deferred. Include missing-history behavior and a human decision.

Acceptance evidence
Reproduce a hand calculation and document any exclusions. Changing only A’s sales leaves B unchanged. Pending and canceled orders do not count as sales. Never claim real accuracy from simulated history.
```

## RF-015 · Private reports and alerts

**Lead** Tablan
**Requires** RF-010, RF-013, RF-014

```text
RF-015 | Private reports and alerts
Summarize completed sales by channel and variety, stock movements and low-stock alerts for the active business. Protect every export and asynchronous job and label the reporting period in Asia/Manila.

Acceptance evidence
Reconcile one day with the ledger. Exclude cancellations and duplicates. Check report and export access for A, B and a buyer.
```

## RF-016 · Isolation and integrity review

**Lead** Chavez + Tablan
**Requires** RF-013, RF-014

```text
RF-016 | Isolation and integrity review
Review the implemented paths for tenant leaks, privilege changes, buyer ownership, cache separation, stale listings, concurrent stock changes and retry safety. Include reports and purchasing if present. Document each verified gap with evidence.

Acceptance evidence
Give a permission matrix and reproducible results for two businesses and two buyers. Inventory and money must reconcile after concurrent confirmation, cancellation, fulfillment and retries. Record any skipped checks.
```

## RF-017 · End-to-end integration

**Lead** Tablan + Mendoza + Chavez
**Requires** RF-016

```text
RF-017 | End-to-end integration
Run the two-store scenario against the PHP API, PostgreSQL, web workspace and Flutter app with disposable synthetic data. Repeat once for cancellation and once after reconnection. Keep a reproducible seed and reset guide for a demo environment.

Acceptance evidence
Show persisted balances after refresh, one pickup receipt, buyer-owned history and unchanged B totals and advice. Record build versions and any blockers.
```

## RF-018 · Mock defense evidence

**Lead** Whole team
**Requires** RF-017

```text
RF-018 | Mock defense evidence
Assemble the demo steps, diagrams, limitations and task evidence for Chapters 1–3. Cross-reference each proposed rubric item with its saved evidence. Keep real field evidence separate from simulations.

Acceptance evidence
Deliver a timed rehearsal, backup recording checklist and evidence matrix with pass, partial, blocked or unverified status. Report only demonstrated points against adviser-approved weights.
```

## CodeRabbit review request

After Tablan opens a PR, use this focus for the review. Submit comments only when authorized.

```text
Review this RiceFlow change against its RF task and approved Option C decisions. Inspect affected code and direct dependencies. Prioritize cross-business reads and writes, buyer ownership, unapproved listings, stale prices, mixed carts, duplicate receipts, overselling, cancellation, rounding and DSS contamination. Identify confirmed defects with a path, impact, reproduction and minimal fix. Flag unresolved product decisions separately. Do not propose unrelated rewrites.
```

Tablan decides which review findings require changes and handles the merge. Give Codex one follow-up at a time. Existing monitoring stays read-only.

## Proposed defense scorecard

Access and isolation 10 · onboarding and publication 10 · inventory 15 · counter sales 10 · Flutter comparison and ordering 10 · seller-specific DSS 10. These total 65 proposed points. The balance covers purchasing 10, advanced order handling 10, reports and alerts 5, and final evaluation and refinements 10. Verify weights with the adviser. Do not infer progress from the number of merged tasks.

## Crosswalk from the previous repository issue drafts

The earlier phase numbers are retained here so existing planning references remain findable. RF identifiers in the sections above are the current stable task IDs.

| Previous draft | Current RF coverage |
|---|---|
| Phase 0: Set up repository, CI, database, and migrations | RF-001; RF-001A is optional |
| Phase 1: Core API authentication, products, and inventory | RF-002 through RF-008 |
| Phase 2A: Order placement and stock reservation | RF-011 and RF-013; reservation timing remains unresolved |
| Phase 2B: Payments, status transitions, and cancellation | RF-013; payment and status mapping remain unresolved |
| Phase 2C: Order history, reorder, receipts, and notifications | RF-013, RF-015, and RF-018 |
| Phase 3: Procurement and awaiting-stock re-check | RF-009; awaiting-stock behavior requires a status-flow decision |
| Phase 4A: Simulated demand data and forecasting | RF-014 |
| Phase 4B: Reorder recommendations | RF-014 |
| Phase 4C: DSS analytics and dashboards | RF-014 and RF-015 |
| Phase 6: Web admin and staff dashboard | RF-006 through RF-010, RF-014, and RF-015 |
| Phase 7: Web customer storefront | RF-007, RF-011, and RF-013 |
| Phase 8: Expo customer mobile app | Superseded by Flutter marketplace work in RF-012 and RF-013 |
| Phase 9: Finish security, documentation, reports, invoices, and UAT | RF-015 through RF-018 |

The previous draft omitted Phase 5 and used one sequential implementation order. Do not infer work is complete from this mapping. The RF dependency graph and the selected architecture govern scheduling.
