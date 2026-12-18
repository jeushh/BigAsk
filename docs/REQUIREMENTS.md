# Requirements and mock defense

Only mark work complete when a reviewer can repeat the workflow using persistent data. Record date, build, environment, scenario, expected and observed outcomes, evidence and reviewer. Confirm this proposed weighting with the adviser.

Proposal-dependent implementation and evidence remain gated on a decision recorded in `DECISIONS.md`. Where a planning task describes an unapproved proposal as unconditional, interpret that behavior as conditional: verify it only if approved, and otherwise verify the selected alternative. This gate does not weaken confirmed access requirements: private seller operations require active membership, role and permission; buyer operations require ownership; reviewer operations require explicit reviewer permission, with no implied seller access.

|Capability|Proposed points|Tasks|Evidence|
|---|---:|---|---|
|Access and isolation|10|002, 003, 006, 016|Mandatory: authorized staff can read their own business ledger but a cashier in A cannot retrieve B’s ledger; a buyer cannot open another buyer’s order; and a platform reviewer without seller membership cannot inspect private seller data. If RF-015 exports exist in the reviewed build, verify cross-business export denial; otherwise mark export evidence pending RF-015.|
|Seller onboarding and publication|10|004–007|If manual review is approved, review two applications and activate both; otherwise demonstrate the approved onboarding and activation policy. Hide one listing and verify visibility under either policy.|
|Inventory|15|008, 013|Always verify positive transaction inputs, signed ledger direction, transactional reconciliation, and nonnegative physical and reserved balances. Verify `reserved ≤ physical` and hold/release only if the hold model is approved; otherwise verify the selected stock lifecycle and its equivalent concurrency and rollback protections.|
|Counter sales|10|010, 013|One receipt per operation and correct stock under the approved stock model; verify held-stock protection only if holds are approved.|
|Mobile marketplace|10|011–013|Compare public offers, order from one selected seller, block mixed-seller checkout and track the approved status flow. Validate accepted terms server-side and recompute totals using the approved exact representation. Verify pickup and hold-specific evidence only if approved; otherwise verify the selected fulfillment alternative. Do not invent a storage, conversion or rounding rule.|
|DSS|10|014|Explain quantities per store. Flag missing history. No cross-store influence.|
|Purchasing|10|009|Trace supplier purchase to actual receipt.|
|Advanced order handling|10|Follow-up after 013|Confirm exception cases with traders, including missed collection and changes after confirmation.|
|Reports and alerts|5|015|Reconcile exports and alerts within one business.|
|Final evaluation and refinement|10|After 018|Address field findings and measure revised workflows.|

The first six rows total 65 out of 100. RF-017 and RF-018 consolidate evidence for those rows without adding points. The working-system target is 60–70%. No completion percentage is being claimed.

Chapter 1 covers problems, goals and boundaries at participating stores. Chapter 2 compares related systems, marketplace design, inventory integrity and forecasting evidence. The methodology chapter explains participants, consent, system architecture, instruments, security checks, and forecast evaluation. Distinguish field observations from simulations.
