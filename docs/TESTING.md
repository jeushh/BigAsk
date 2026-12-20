# RiceFlow verification plan

This is a planning checklist, not evidence that checks passed. The checkout contains Laravel backend and migration files, Flutter client files, package manifests, tests, and a CI workflow. Their presence does not prove RF-001 acceptance or passing CI. The commands and environment must be confirmed from the actual package files, and successful outputs with commit/workflow evidence must be recorded before claiming completion. The documentation reconciliation did not run application tests or builds. Use synthetic data only unless field use and consent are approved.

## Local PostgreSQL roles and targeted tests

For local development, configure `backend/.env` with `riceflow_dev` and `riceflow_dev_app`. Keep the password blank in the tracked example and store the actual local password only in an untracked secret-bearing file or password manager. Do not use migration credentials as the Laravel runtime credentials.

The guarded test migration runner accepts only `migrate` and `rollback` and pins the test database identity to `riceflow_test` on `127.0.0.1:5432` under `riceflow_test_migrator`. Before using it locally, provision that dedicated disposable test database and role separately, confirm it has no valuable data, then provide `RICEFLOW_TEST_MIGRATION_HOST`, `RICEFLOW_TEST_MIGRATION_PORT`, `RICEFLOW_TEST_MIGRATION_DATABASE`, `RICEFLOW_TEST_MIGRATION_USERNAME`, and `RICEFLOW_TEST_MIGRATION_PASSWORD` only to the runner process. Do not put these values in tracked files or the ordinary application `.env`.

After guarded migration, an authorized database owner may apply the explicit test runtime permissions represented by `backend/bin/grant-ci-test-permissions.sh`. That script refuses targets other than `riceflow_test` at `127.0.0.1:5432`. Review its grants before adapting it locally. It is a test-specific permission matrix, not the production authorization model. Run database-backed PHPUnit tests only with `riceflow_test_app`, never the migrator role. CI provisions ephemeral passwords and a fresh PostgreSQL service, applies guarded migrations, grants the test matrix, then runs tests under the restricted runtime role.

CI discovers the configured PHPUnit suites, verifies that `ConcurrentStockTest` is listed, and runs them once with skipped and empty suites treated as failures. A preflight checks the required PCNTL/POSIX functions. During guarded migration, CI blocks the default database connection and points the configuration cache to an unavailable path. The runtime test step uses its own test connection configuration. CI revokes PUBLIC access to the test database and public schema, then grants only the specified roles access.

## Archive prototype

The supplied Phase 0 ZIP includes `prototype/RiceFlow.html` and `tests/dashboard.cjs`; neither file is present in this checkout. They are a disposable local UI illustration and browser check, not an implemented marketplace or evidence of persistent tenant isolation. If the team chooses to use the archive, review it separately and label any screenshots as prototype fixtures.

## Future tenant and transaction checks

- Create two synthetic businesses, separate staff, and two buyers; confirm seller reads and writes require active membership, role, and permission. Check that staff cannot read or change another business's products, stock, orders, reports, purchases, or DSS, and that a buyer cannot read another buyer's order.
- Confirm platform review requires explicit reviewer permission and does not grant private seller access. Check that pending or rejected sellers and hidden offers cannot receive new orders.
- Compare public offers and submit a multi-seller cart. Verify that independent seller orders are created with all-or-nothing initial reservations, or no orders/reservations if any seller order cannot be accepted. Reject stale terms and verify totals are recomputed on the server.
- Test positive integer-gram transaction magnitudes separately from signed ledger movement quantities: receipts/restorations increase physical stock, sales/deductions decrease it, and reasoned adjustments may use either sign. Assert physical and reserved balances never become negative and `reserved ≤ physical`. Verify valid order submission reserves immediately, carts do not reserve, fulfillment reduces physical and reserved balances, cancellation releases reservations, and counter sales/transfers/damaged-stock removals cannot consume reserved quantities. Test duplicate requests, rollback, atomic multi-seller reservations, and concurrent attempts for the last quantity. Reject sub-gram inputs. Assert money reconciliation under the approved rounding and costing rules.
- Check that a supplier or product from business B cannot be referenced by a purchase or stock movement for business A.
- Confirm reports, exports (when RF-015 is implemented), cache keys, async work, and identical product names remain scoped to each business.
- Ensure DSS inputs and results are independent by tenant/branch. Replenishment history includes actual fulfilled sales exactly once and excludes pending, rejected, expired, and cancelled orders. Include completed counter sales. Keep weekly order-demand reporting as a separate measure with its own defined population.

## Two-store acceptance scenario

Use the synthetic scenario in [SPEC.md](SPEC.md). Run one fulfillment case and a fresh cancellation case. Expected outcomes are A ending at 188 kg and ₱3,844 in sales after fulfillment, or A at 238 kg and ₱744 after cancellation. The 50 kg order reserves at submission while physical stock remains 250 kg until fulfillment. B remains at 150 kg and ₱0 in either run. Repeat with two buyers, refresh clients, and check that each buyer sees only their own history. These are targets, not verified results.

## DSS evaluation

Record model among SMA, WMA, and SES (including alpha), eligible date range, units, actual/predicted pairs, exclusions, time-ordered split, and MAE. Keep replenishment demand from fulfilled sales separate from weekly order-demand reporting. Apply the approved sufficiency, horizon, zero/missing/stockout, and tie-breaking rules. Keep hand-computed formula checks separate from results on real participants. Do not claim measured forecast accuracy from simulated history. Tenants and branches must use disjoint histories even when they sell the same variety.

