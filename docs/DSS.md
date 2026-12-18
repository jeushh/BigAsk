# Decision Support System by tenant, branch, and stock item

The owner-approved DSS direction is statistical demand forecasting and rule-based replenishment advice. This document records the selected method families and data boundaries. It is a planning contract, not evidence of implemented forecasts or validated accuracy. Exact windows, minimum sample sizes, selection ties, and replenishment formulas remain open for RF-014.

## Approved demand and forecast behavior

- Forecast independently by tenant, branch, and stock item. Seller advice and inputs remain private to the authorized tenant. One tenant's data must not affect another tenant's results.
- Use actual fulfilled sales as the primary replenishment demand history. Preserve historical weekly order-demand reporting as a distinct measure. Do not treat them as one series or metric.
- Supported statistical candidate methods are Simple Moving Average (SMA), Weighted Moving Average (WMA), and Simple Exponential Smoothing (SES). Evaluate SES alpha values 0.1 to 0.9 in 0.1 increments.
- Automatically select among eligible models using comparable historical MAE and time-ordered validation without future-data leakage. Record forecast history, model/version and parameters, training inputs/range, validation observations, accuracy measurements, exclusions, and generation time.
- Provide daily and weekly forecasts. Exact windows, horizons, candidate-period settings, validation splits, and deterministic tie-breaking require approval before implementation.
- Distinguish observed zero demand from missing data and stockout periods. Require sufficient history before model selection. Clearly label simulated data and insufficient-history forecasts. A model fallback and its display remain to be specified.
- Support scheduled and authorized on-demand generation. Advice is explainable and requires a human decision. Never create purchase orders or modify inventory automatically.

## Replenishment and inventory signals

Reorder points must use forecast demand, supplier lead time, and safety stock. Account for reservation timing and eligible incoming deliveries without double-counting demand. Show the quantities, periods, and assumptions used. Provide low-stock alerts, stockout risk, overstock detection, suggested purchase quantities, and slow-moving inventory indicators. Slow-moving inventory is positive stock with no sales during the prior 30 days.

The following formula choices remain open: forecast aggregation and horizon, definition of lead time, safety-stock service level, relationship of current reservations to forecast demand, eligible inbound receipt timing, incoming-delivery confidence, reorder-point calculation, and package-rounding rule for suggested purchases. These must be defined consistently with the gram quantity model and verified-receipt procurement model. Historical reorder formulas below are retained as traceability only.

## Validation and data integrity

- Keep validation chronological and never train on observations later than the forecast origin. Model candidates must be scored on comparable target dates and series. Do not compare different windows or populations without documenting how comparability is preserved.
- Report MAE with units, dates, sample count, and exclusions. Store model parameters and the resulting accuracy measurement with forecast history. Clarify how zero-demand series, incomplete days/weeks, closures, stockouts, reversals, and insufficient history participate before implementation.
- Use completed counter sales and fulfilled orders exactly once as actual sales. Pending, rejected, expired, and cancelled orders are not fulfilled sales. Preserve historical order-demand reporting independently, with its approved historical order population clearly labeled.
- A sale can affect inventory immediately and enters demand history according to its recognized fulfillment date and the approved daily/weekly bucket rule. Procurement quantities become inventory only after verified receipt. Eligible expected deliveries may inform supply coverage under the approved timing rule without becoming on-hand stock.
- Test tenant and branch isolation using the same stock item/variety labels. Changing only tenant A's history must leave tenant B's inputs, forecasts, and recommendations unchanged.
- Synthetic examples and simulated history must be labeled. Never claim field accuracy from simulated data.

## Earlier weekly DSS requirements retained for traceability

The previous single-business specification used a separate weekly order-demand series and different methods. Preserve this history and any requirements that remain useful, while mapping it against the approved D-08 behavior before RF-014. Do not silently reintroduce its metric or demand population into replenishment forecasting.

- Weekly demand summed order-line quantities for orders not canceled, grouped by Monday-start Manila-time week of `created_at`; empty weeks counted as zero, and `awaiting_stock` counted as customer order demand.
- Forecast generation ran weekly as a scheduled job and on demand by an administrator. The approved direction now calls for scheduled and authorized on-demand generation, with precise schedule/permissions to define.
- The previous four-week horizon used a four-week moving average, SES, and Holt's linear trend. It held out the last four weeks and selected by WAPE, with eight weeks minimum history. Low history fell back to a simple average with low confidence. All-zero history forecast zero with null WAPE. Forecast quantities were rounded upward. D-08 instead approves SMA, WMA, and SES, time-ordered validation, and comparable MAE for model selection. Holt and WAPE are not the approved model-selection method.
- The previous reorder rule used up to 12 weekly observations, minimum four; safety stock `Z × sigma_w × sqrt(L / 7)` with default `Z=1.65`; reorder point `d_w × (L / 7) + safety stock`; and suggested quantity based on forecast demand for lead time plus one week, less on-hand and ordered PO quantities, rounded up to sacks. These numerical choices are historical and require review against the new reservation/incoming-delivery requirements.
- Historical analytics included 90-day revenue ABC classification, positive-stock/no-sales-in-30-days slow-moving flag, retail/wholesale margin views against received cost, and a default 5% purchase-cost-rise alert. The 30-day slow-moving definition is retained in D-08. ABC, margin, and cost-rise features/defaults require explicit RF-014/RF-015 mapping.
- Earlier reproducible simulations used approximately 18 months of orders with trend, seasonal bumps, noise, and stockouts. Generated data may support demos but must be labeled simulated.

## RF-014 details requiring approval

Decide exact daily and weekly aggregation windows and horizons, sufficient sample sizes, candidate windows/weights for SMA and WMA, comparison periods, validation split, model tie-break, fallbacks, zero/missing/closure/stockout/reversal treatment, Manila date boundaries, and schedule and on-demand permissions. Decide lead-time and eligible-delivery semantics, safety-stock and reorder-point formula, reservation overlap handling, exact suggested purchase quantity and packaging rounding, and whether to retain ABC/margin analytics. Preserve weekly order-demand reporting as a separate metric even if its details require definition.
