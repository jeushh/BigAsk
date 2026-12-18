# Reordering per business and variety

This daily method is a proposal for RF-014. Reconcile it with the existing weekly method before implementation.

Use seven complete local days of fulfilled sales, excluding today. Include valid zero-sales days. Flag closures, missing entries and stockouts for review. Without reliable history show an owner-defined minimum-stock warning and withhold numeric forecasts.

1. Sum kilograms sold over seven days. Divide by seven.
2. Multiply by supplier lead time in days plus one day until the next review to estimate baseline demand for horizon H.
3. Sum confirmed pickups scheduled within H. The proposed target is the larger of baseline demand and pickups due within H, plus the safety buffer. This overlap rule remains subject to RF-014 review.
4. Identify reservations for pickups scheduled after H. Since physical stock includes those reserved kilograms, subtract those outside-horizon reservations from physical stock to calculate stock available to H. Do not subtract holds for pickups within H again: those pickups are already represented in the target. Count reliable incoming shipments due within H as additional supply, then calculate `gap = max(0, target - (physical stock - reservations after H) - incoming shipments due within H)`. Flag any earlier shortage before expected delivery separately.
5. Divide a positive gap by supplier sack weight and round up. Show zero when the gap is zero or negative. The owner reviews the quantity and budget. The method's units and rounding remain proposals pending the storage and DSS decisions.

Worked test — 140 kg in seven days, three delivery days, one review day, 30 kg due for pickup, 15 kg buffer, 45 kg on hand, 10 kg incoming, 25 kg per sack. Target = max(80,30) + 15 = 95 kg. Gap = 40 kg. Suggest two sacks.

Reservation example — if physical stock is 130 kg, 100 kg is reserved for a pickup after H, forecast demand within H is 40 kg, and there are no pickups within H, buffer, or incoming shipments, only 30 kg is available to H. The proposed method therefore has a 10 kg gap. If 50 kg is instead reserved for a pickup inside H, that pickup is counted in the target once; its 50 kg hold is not subtracted from stock coverage a second time.

The demo assumes complete synthetic data and zero incoming shipments and reservations. A sale today updates the quantity on hand immediately. It enters the seven-day baseline tomorrow.

For evaluation, compare each estimate for target day D with the actual fulfilled sales recorded on D. Same-weekday sales from the prior week may be a separate baseline forecast for D; score that baseline against the same target-day actuals. Do not use prior-week sales as the actual value for D. Report mean absolute error in kg per day by variety, date count, and exclusions. Keep synthetic arithmetic tests separate from field results.

## Data boundary and evaluation

Aggregate fulfilled pickups and completed counter sales once per sale for one business and variety. Exclude pending, canceled and declined orders. Exclude another trader’s demand even when both sell the same variety. Ignore marketplace views as demand. Use the approved handling for reversals and incomplete days. If purchasing is unavailable, disclose that the sample assumes no incoming deliveries.

The earlier repository method evaluates weekly demand with WAPE. If retained, use a chronological holdout, divide total absolute error by total actual demand and report WAPE as undefined when actual demand sums to zero. Keep low-history fallback, stockout days and all-zero behavior explicit. Do not combine daily MAE and weekly WAPE into one score.

A human reviews each recommendation. Do not auto-submit a purchase. Change only Store A’s history and verify Store B’s inputs and result stay the same.

## Previous weekly DSS requirements to reconcile

The prior revision's `docs/SPEC.md` defined an eight-week minimum history and a different weekly method. The rules below preserve that historical method for comparison until RF-014 selects one; do not merge its metrics or inputs into the daily proposal by assumption.

- Weekly product demand is the sum of order-line quantities for orders not canceled, bucketed by the Monday-start Manila-time week of each order's `created_at`. Empty weeks count as zero. The former rules included `awaiting_stock` demand because it is customer demand even before fulfillment.
- The original specification required forecast generation weekly as a scheduled job and on demand by an administrator. These are historical run triggers only; they do not approve the proposed daily DSS method.
- Forecast the next four weeks. Historical candidate methods were a four-week moving average, simple exponential smoothing with alpha values from 0.1 through 0.9 in increments of 0.1, and Holt's linear trend. Preserve this candidate set as historical specification only; it does not select the final DSS method. Hold out the last four weeks and choose the method with lowest WAPE: total absolute error divided by total actual demand. Do not use MAPE. Minimum history is eight weeks; less history falls back to a simple average with low confidence. All-zero history forecasts zero and has null WAPE. No prior forecast displays “No forecast yet”. Forecast quantities are rounded up and never below zero.
- The former reorder window was up to the last 12 weekly observations with a minimum of four. Let weekly demand mean be `d_w`, standard deviation be `sigma_w`, lead time days be `L`, and configurable service factor be `Z` (default 1.65). Safety stock is `Z × sigma_w × sqrt(L / 7)`. Reorder point is `d_w × (L / 7) + safety stock`. Suggested quantity is average predicted weekly demand times `(L + 7) / 7`, plus safety stock, minus stock on hand and quantities on ordered purchase orders; floor at zero and round up to whole sacks.
- Days of stock is stock on hand divided by average predicted daily demand; it is null and displays “—” when predicted demand is zero. An administrator must explicitly accept a reorder point change. Show calculation inputs.
- Historical weekly analytics (not approval of retained revised features): sort products by 90-day revenue descending before applying ABC thresholds. Class A applies while cumulative revenue share before the product is below 80%; B applies below 95%; otherwise C. Zero-revenue products are C. Flag slow-moving stock only when stock on hand is positive and there were no sales during the previous 30 days. The historical margin view charted average received purchase unit cost by product/month against both retail and wholesale prices; gross margin for each tier was `(selling price - latest received unit_cost) / selling price`. The historical cost-rise alert compared the latest received unit cost with the previous purchase cost. Both historical alert defaults were 5%: margin threshold and cost-rise threshold. These analytics and defaults remain subject to RF-014/RF-015 decisions.
- The earlier generator used approximately 18 months of reproducible simulated orders with trend, seasonal bumps, noise, and stockouts. These remain possible demo data requirements; generated data must be labeled simulated.

Before implementation, decide: daily or weekly aggregation; sales or order demand; treatment of pending/held/declined/canceled orders; history completeness and closure/stockout handling; forecast horizon and evaluation metric; lead time and incoming purchase treatment; low-history behavior; retained ABC/margin analytics; and when recommendations may be accepted. Whatever method is chosen must be isolated by business and explain its inputs.

