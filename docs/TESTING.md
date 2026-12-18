# RiceFlow verification plan

This is a planning checklist, not evidence that the application or tests exist. The current checkout has no application packages, migrations, or runnable test commands. RF-001 should document actual local checks once the foundation exists. Use synthetic data only unless field use and consent are approved.

## Archive prototype

The supplied Phase 0 ZIP includes `prototype/RiceFlow.html` and `tests/dashboard.cjs`; neither file is present in this checkout. They are a disposable local UI illustration and browser check, not an implemented marketplace or evidence of persistent tenant isolation. If the team chooses to use the archive, review it separately and label any screenshots as prototype fixtures.

## Future tenant and transaction checks

- Create two synthetic businesses, separate staff, and two buyers; confirm seller reads and writes require active membership, role, and permission. Check that staff cannot read or change another business's products, stock, orders, reports, purchases, or DSS, and that a buyer cannot read another buyer's order.
- Confirm platform review requires explicit reviewer permission and does not grant private seller access. Check that pending or rejected sellers and hidden offers cannot receive new orders.
- Compare two offers, select one seller, and reject a mixed-seller request without partial effects. Reject stale price versions and verify totals are recomputed on the server.
- Under the selected stock model, test positive transaction input magnitudes separately from signed ledger movement quantities: receipts/restorations increase physical stock, sales/deductions decrease it, and reasoned adjustments may use either sign. Assert physical and reserved balances never become negative, `reserved ≤ physical` when holds apply, and movement/balance reconciliation matches the selected model. Test stock receipt, counter sale, order confirmation, cancellation, paid pickup, duplicate requests, rollback, and concurrent attempts for the last quantity. Test whole-gram input only if the team approves it in the precision decision. Assert money reconciliation.
- Check that a supplier or product from business B cannot be referenced by a purchase or stock movement for business A.
- Confirm reports, exports (when RF-015 is implemented), cache keys, async work, and identical product names remain scoped to each business.
- Ensure DSS inputs and results are independent by business; pending, canceled, declined, duplicate, and counter-sale treatment must match the method the team approves.

## Two-store acceptance scenario

Use the synthetic scenario in [SPEC.md](SPEC.md). Run one collection case and a fresh cancellation case. Expected outcomes for the proposed hold model are A ending at 188 kg and ₱3,844 in sales after paid collection, or A at 238 kg and ₱744 after cancellation. B remains at 150 kg and ₱0 in either run. Repeat with two buyers, refresh clients, and check that each buyer sees only their own history. These are targets, not verified results.

## DSS evaluation

Record method, eligible date range, units, actual/predicted pairs, exclusions, and error metric. Keep hand-computed formula checks separate from results on real participants. Do not claim measured forecast accuracy from simulated history. A and B must use disjoint business histories even when they sell the same variety.

