# RiceFlow interface guide

RiceFlow should feel like a careful trading ledger: practical, trustworthy, and easy to scan. Keep stock, prices, seller identity, and order state clear. Apply this guide to seller web workspaces and the Flutter buyer marketplace. Final component and font packaging depends on RF-001 decisions.

## Surfaces and identity

- Seller web workspace: desktop-first, information-dense, responsive down to tablet. Keep the active store name visible on every private page and action.
- Buyer marketplace: mobile-first, compare offers across stores, and keep the selected seller visible through cart, checkout, and tracking.
- Platform review: separate application decisions from seller operations. Reviewers do not see private sales, supplier costs, stock, or DSS panels by default.
- Business switching must clear stale data, filters, and cached summaries. Do not make a store switch look like a buyer marketplace transition.

## Visual direction

Use the former guide's deep green, amber, and neutral palette as a visual starting point, pending design review against the supplied prototype:

```css
:root {
  --paddy-700: #1f5a3d;
  --paddy-600: #2a7350;
  --paddy-50: #e8f1ec;
  --gold-500: #c98a1b;
  --gold-100: #f7ecd3;
  --ink-900: #1e2b25;
  --ink-600: #4c5b53;
  --ink-400: #7a877f;
  --line: #dce3de;
  --surface: #f6f8f6;
  --card: #ffffff;
  --success: #2e7d4f;
  --warning: #a8670f;
  --danger: #b3261e;
  --info: #2a6f97;
}
```

Use green for primary actions, amber for attention such as low stock or low-confidence simulated advice, and neutrals for work surfaces. Do not use gradients or color alone to communicate status. Review these tokens for contrast before UI implementation.

Typography in the prior guide was Bricolage Grotesque for display and IBM Plex Sans for body/UI, with a system fallback. These are visual proposals, not dependencies. Confirm that choices fit the web stack and Flutter font bundling before implementation. Use tabular numerals for prices and stock counts. Use sentence case and plain wording; say “sack” when referring to a package.

## Layout and behavior

- Seller workspace: persistent navigation with a visible active-store label; page title left and primary action right; keep dashboard metrics in a plain row; use filters above tables, sticky headers where useful, pagination below, and right-align numeric columns.
- Buyer catalog: search and filters for variety and municipality; compare price per kg, grade where known, pack size, store, and availability. Never imply a public availability indicator is a guaranteed reservation.
- Cart: show one seller at a time. If a buyer adds a different store's offer, explain that the cart must be kept or replaced. The server still rejects mixed-seller submissions.
- Stock: once the hold model is approved, label on-hand, held, and available quantities separately. Until then, do not present a mock hold model as implemented behavior.
- DSS: display a persistent “Simulated data” label for generated data; show method, period, units, input dates, confidence/missing-history state, and the values behind each recommendation.
- Tables: keep rows readable, numeric columns aligned, and long tables usable at narrow widths. Avoid identical metric cards and horizontal scrolling where a better responsive layout is possible.

## Components and accessibility

The selected direction includes shadcn/ui for web and Flutter/Dart for mobile. shadcn/ui is React-oriented, so confirm the React/TypeScript and integration proposal before choosing components. Do not assume React Native Paper remains in the mobile stack.

Use visible labels, inline validation, keyboard operation, clear focus indicators, accessible contrast, and touch targets of at least 44 px in mobile flows. Pair status color with an icon and text. Respect reduced-motion preferences. Use descriptive action labels such as “Confirm order,” “Receive stock,” and “Save changes.” Error text should explain the problem and the next action.

## Marketplace and private-workspace states

Design loading, empty, unavailable, offline, retry, stale-price, seller-pending, seller-suspended, and permission-denied states. Never leak another business's private data in a switched-workspace transition or show another buyer's order. Identify fixtures and simulated data in any prototype or screenshot shared as evidence.
