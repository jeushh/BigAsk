# Reordering per business and variety

This daily method is a proposal for RF-014. Reconcile it with the existing weekly method before implementation.

Use seven complete local days of fulfilled sales, excluding today. Include valid zero-sales days. Flag closures, missing entries and stockouts for review. Without reliable history show an owner-defined minimum-stock warning and withhold numeric forecasts.

1. Sum kilograms sold over seven days. Divide by seven.
2. Multiply by supplier lead time in days plus one day until the next review.
3. Take the larger of that forecast and confirmed pickups due during the period. Add the safety buffer. Round the target up to a gram.
4. Subtract physical stock and reliable incoming shipments due in time. Do not subtract reservations twice. Flag any earlier shortage before expected delivery separately.
5. Divide a positive gap by supplier sack weight and round up. Show zero when the gap is zero or negative. The owner reviews the quantity and budget.

Worked test — 140 kg in seven days, three delivery days, one review day, 30 kg due for pickup, 15 kg buffer, 45 kg on hand, 10 kg incoming, 25 kg per sack. Target = max(80,30) + 15 = 95 kg. Gap = 40 kg. Suggest two sacks.

The demo assumes complete synthetic data and zero incoming shipments and reservations. A sale today updates the quantity on hand immediately. It enters the seven-day baseline tomorrow.

For actual evaluation, compare next-day estimates against same-weekday sales a week earlier, using the same eligible test dates. Report mean absolute error in kg per day by variety, date count and exclusions. Keep synthetic arithmetic tests separate from field results.

## Data boundary and evaluation

Aggregate fulfilled pickups and completed counter sales once per sale for one business and variety. Exclude pending, canceled and declined orders. Exclude another trader’s demand even when both sell the same variety. Ignore marketplace views as demand. Use the approved handling for reversals and incomplete days. If purchasing is unavailable, disclose that the sample assumes no incoming deliveries.

The earlier repository method evaluates weekly demand with WAPE. If retained, use a chronological holdout, divide total absolute error by total actual demand and report WAPE as undefined when actual demand sums to zero. Keep low-history fallback, stockout days and all-zero behavior explicit. Do not combine daily MAE and weekly WAPE into one score.

A human reviews each recommendation. Do not auto-submit a purchase. Change only Store A’s history and verify Store B’s inputs and result stay the same.

## Previous weekly DSS requirements to reconcile

The earlier `docs/SPEC.md` approved an eight-week minimum history and a different weekly method. Keep this specification available until RF-014 selects one method; do not merge its metrics or inputs into the daily proposal by assumption.

- Weekly product demand is the sum of order-line quantities for orders not canceled, bucketed by Monday-start week in Manila time. Empty weeks count as zero. The former rules included `awaiting_stock` demand because it is customer demand even before fulfillment.
- Forecast the next four weeks. Candidate methods are a four-week moving average, simple exponential smoothing with alpha from 0.1 through 0.9, and Holt's linear trend. Hold out the last four weeks and choose the method with lowest WAPE: total absolute error divided by total actual demand. Do not use MAPE. Minimum history is eight weeks; less history falls back to a simple average with low confidence. All-zero history forecasts zero and has null WAPE. No prior forecast displays “No forecast yet”. Forecast quantities are rounded up and never below zero.
- The former reorder window was up to the last 12 weekly observations with a minimum of four. Let weekly demand mean be `d_w`, standard deviation be `sigma_w`, lead time days be `L`, and configurable service factor be `Z` (default 1.65). Safety stock is `Z × sigma_w × sqrt(L / 7)`. Reorder point is `d_w × (L / 7) + safety stock`. Suggested quantity is average predicted weekly demand times `(L + 7) / 7`, plus safety stock, minus stock on hand and quantities on ordered purchase orders; floor at zero and round up to whole sacks.
- Days of stock is stock on hand divided by average predicted daily demand; it is null and displays “—” when predicted demand is zero. An administrator must explicitly accept a reorder point change. Show calculation inputs.
- Retained weekly analytics in the earlier plan include 90-day revenue ABC classification (A while cumulative share before the product is below 80%, B below 95%, otherwise C; zero-revenue products are C), a 30-day slow-moving flag, monthly received-cost versus retail/wholesale price trend, gross margin percentage, and configurable margin/cost-rise alerts.
- The earlier generator used approximately 18 months of reproducible simulated orders with trend, seasonal bumps, noise, and stockouts. These remain possible demo data requirements; generated data must be labeled simulated.

Before implementation, decide: daily or weekly aggregation; sales or order demand; treatment of pending/held/declined/canceled orders; history completeness and closure/stockout handling; forecast horizon and evaluation metric; lead time and incoming purchase treatment; low-history behavior; retained ABC/margin analytics; and when recommendations may be accepted. Whatever method is chosen must be isolated by business and explain its inputs.
