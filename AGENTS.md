# AGENTS.md

Shared instructions for every AI coding agent and every developer on this repo.
Keep this file short. When an agent repeats a mistake, add a rule here.

## Project

Rice Trading Platform: a web dashboard for admin and staff, a customer storefront, a customer mobile app, and a decision support system (DSS) for demand forecasting and reorder recommendations. It is built for a rice trading business in Cavite, Philippines. This is a BSIT capstone project.

Read these before changing anything:

- `docs/SPEC.md`: requirements, order status flow, DSS formulas, data model, API outline
- `docs/DESIGN_GUIDE.md`: colors, typography, components, screen layouts
- `docs/DECISIONS.md`: choices made where the spec was unclear (create it if it is missing)

If the code and the spec disagree, stop and flag it. Do not silently pick one.

## Layout and commands

Update this section as soon as the real scripts exist. The stack is defined in SPEC section 4. If the team changes it, change this section too.

- `api/`: Node.js, TypeScript, NestJS, TypeORM, REST API, PostgreSQL
- `web/`: React, Tailwind, shadcn/ui (admin, staff and storefront)
- `mobile/`: Expo managed React Native customer app

There is no shared package or monorepo tooling in v1.

In each package:

- `npm run lint`
- `npm run typecheck`
- `npm test`

In `api/`:

- `npm run db:migrate`
- `npm run db:seed` (demo accounts and simulated data)

Definition of done: lint, typecheck and tests pass, new logic has tests, and the spec is updated if behavior or schema changed.

## Rules that must never break

- Money is never a float. Use DECIMAL in the database and a decimal-safe type in code. Currency is PHP, shown like ₱1,250.00.
- Prices are computed on the server. Never trust a price sent by the client. Order items store `unit_price` at order time.
- `products.stock_on_hand` changes only by inserting `stock_movements` inside a database transaction. Never update it directly. It must never go below zero.
- Confirming an order deducts stock inside a transaction with row locks, so two orders cannot oversell the same stock. Cancelling after deduction restores stock.
- Order status changes follow SPEC section 6 only, and every change writes `order_status_history`.
- A retailer gets `wholesale_price` only when `customers.wholesale_approved` is true.
- Role checks happen on the server for every endpoint.
- DSS recommendations never change data on their own. A person must accept them.
- Data from the demo generator is simulated and must be labeled as simulated in the UI and in documents.

## Code style

- TypeScript strict mode. No `any`. No `ts-ignore` without a comment explaining why.
- Business rules live in services, not in controllers, UI components or scattered SQL.
- Validate all input at the API boundary (zod or class-validator). Return one consistent error shape: `{ "error": { "code": "...", "message": "..." } }`.
- Use the ORM or query builder with parameters. Never build SQL by joining strings.
- Write small functions with clear names. Prefer plain, readable code over clever code.
- Comments explain why, not what.
- Store timestamps in UTC and display them in Asia/Manila time.
- Database changes go in a new migration. Never edit a migration that is already merged.
- UI follows `docs/DESIGN_GUIDE.md`. Use the shared components and design tokens. Do not hardcode colors, fonts or spacing.
- Do not add a dependency without writing the reason in the PR description.

## Testing

- Unit tests for price tiers, stock deduction and restoration, status transitions, forecast methods and reorder formulas. Use hand-computed examples for the formulas.
- API tests for the full order flow, including two orders competing for the last stock.
- Never delete or weaken a test, and never disable a lint rule, just to make a check pass. Fix the cause or ask.

## Working in git (two developers, different AI tools)

- Never commit to `main`. Use a branch named `feature/<module>-<short-name>` or `fix/<short-name>`.
- Each developer owns different modules at the same time. Agree on it in the GitHub issue first, to avoid merge conflicts.
- One logical change per pull request. Keep diffs small. Do not mix refactoring with new features.
- Commit messages are short and imperative, for example `Add stock movement service`.
- Merge or rebase `main` into your branch every day. Resolve conflicts carefully and never by deleting the other person's work.
- The other developer reviews every pull request. CI must pass before merging.
- Run the code before opening a pull request. AI-written code that was never run is not merged.
- Schema changes: add a new migration, update SPEC section 8 in the same pull request, and tell the other developer.
- Never commit `.env`, keys or real customer data. Keep `.env.example` up to date.

## For AI agents

- These rules apply to every agent, whatever tool it runs in. Do not create tool-specific copies of them.
- Read the relevant spec section first. Make the smallest change that completes the task.
- Do not refactor or reformat code unrelated to the task.
- If the spec is unclear, choose the simplest reasonable option, record it in `docs/DECISIONS.md`, and mention it in your summary.
- Do not invent features, endpoints or tables that are not in the spec.
- When you finish, report what changed, how you tested it, and anything left undone.
