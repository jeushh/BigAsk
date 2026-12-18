# Historical design guide — superseded by ../DESIGN_GUIDE.md

This file is a historical, superseded, non-authoritative visual reference. Current approved interface guidance is in [../../AGENTS.md](../../AGENTS.md), [../DECISIONS.md](../DECISIONS.md), [../SPEC.md](../SPEC.md), and [../DESIGN_GUIDE.md](../DESIGN_GUIDE.md). The historical screenshots [riceflow-dashboard-v1-desktop.jpg](riceflow-dashboard-v1-desktop.jpg) and [riceflow-dashboard-v1-mobile.jpg](riceflow-dashboard-v1-mobile.jpg) are visual references only, not evidence of current implementation or approved business rules. They contain obsolete reservation wording and imply exact stock is shared with the mobile catalog. Public marketplace availability must follow the current approved coarse-availability and privacy rules.

Visual and writing rules for the Rice Trading Platform. Every screen on web and mobile follows this guide. Use the tokens below instead of hardcoding values.

## 1. Direction

Practical, trustworthy and numbers first. The product should feel like a well-kept ledger in a clean warehouse office, not a startup landing page. Stock levels, prices and order status must be readable at a glance.

There is one memorable element: the sack-tag product card (section 6). Everything else stays quiet and disciplined.

Three surfaces:

1. Admin and staff dashboard: desktop first, dense, 14 px base text.
2. Customer storefront: responsive web, 16 px base text.
3. Customer mobile app: touch first, 16 px base text.

## 2. Color tokens

```css
:root {
  --paddy-700: #1f5a3d;   /* primary actions, links, selected states */
  --paddy-600: #2a7350;   /* primary hover */
  --paddy-50:  #e8f1ec;   /* selected row, soft highlight */
  --gold-500:  #c98a1b;   /* attention accents, icons */
  --gold-100:  #f7ecd3;   /* sack-tag background, wholesale badge */
  --ink-900:   #1e2b25;   /* main text */
  --ink-600:   #4c5b53;   /* secondary text */
  --ink-400:   #7a877f;   /* placeholders, disabled (never for essential text) */
  --line:      #dce3de;   /* borders and dividers */
  --surface:   #f6f8f6;   /* page background */
  --card:      #ffffff;   /* cards, tables, dialogs */
  --success:   #2e7d4f;
  --warning:   #a8670f;
  --danger:    #b3261e;
  --info:      #2a6f97;
}
```

Rules:

- Use `--paddy-700` for the main action only. One primary button per screen.
- Use gold for things that need attention (low stock, wholesale badge, forecast with low confidence). Never put white text on gold. Use `--ink-900` on `--gold-100`.
- No gradients. No colored shadows. No dark mode in v1.
- Status color is always paired with an icon and a text label. Never color alone.

## 3. Typography

- Display: **Bricolage Grotesque** (600 to 700). Used for page titles and storefront headlines only.
- Body and UI: **IBM Plex Sans** (400, 500, 600).
- Both are open-source fonts. Bundle the font files in the app instead of loading them at runtime on mobile.
- Fallback stack: `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`.
- Numbers: `font-variant-numeric: tabular-nums` in tables, prices and stock counts. Right-align numeric columns.

Scale (px): 12, 14, 16, 18, 20, 24, 32, 40.

- Admin base size 14. Storefront and mobile base size 16.
- Body line height 1.5. Headings line height 1.25.
- Keep text lines under 70 characters.
- Sentence case everywhere. No all-caps labels. No decorative letter spacing.

## 4. Shape, spacing and depth

- Spacing on a 4 px grid: 4, 8, 12, 16, 24, 32, 48.
- Radius: 4 for inputs, buttons and table elements. 8 for cards and dialogs. Full pill shape only for status badges.
- Cards have a 1 px `--line` border and no shadow.
- Shadow only on floating layers (dropdowns, dialogs, toasts): `0 4px 16px rgba(30, 43, 37, 0.12)`.
- Icons: Lucide (`lucide-react` on web, `lucide-react-native` on mobile), 20 px, stroke 1.75. No emoji as icons.

## 5. Layout

### Admin and staff dashboard

```
+---------+---------------------------------------------------+
| Logo    |  Search                          Bell    Profile  |
| Orders  +---------------------------------------------------+
| Stock   |  Dashboard                                        |
| Buying  |  Today's sales | Pending | Waiting | Low stock    |
| DSS     |  ------------------------------------------------ |
| Reports |  Low-stock items (table)   |  Demand forecast     |
| Users   |                            |  (chart)             |
+---------+---------------------------------------------------+
```

- Sidebar 240 px, collapsible. Content max width 1280 px.
- Page title on the left and the primary action on the right.
- The four key figures are a plain row separated by dividers, not four boxed cards.
- Tables: sticky header, 44 px rows, filters above, pagination below, numbers right-aligned.
- Detail pages use two columns: details on the left, history on the right.
- Use skeleton rows while loading. Avoid full-page spinners.

### Storefront

- Header with logo, search and cart. Filter chips for variety and package size.
- Product grid: 2 columns on phones, 3 on tablets, 4 on desktop.
- Checkout is one page with a sticky order summary.

### Mobile app

- Bottom tabs: Shop, Cart, Orders, Account.
- Order tracking is a vertical timeline of statuses with the current one highlighted.
- Touch targets are at least 44 px. The checkout button is fixed at the bottom of the screen.
- Pull down to refresh the order list.

## 6. Sack-tag product card

```
+------------------------+
|  [ photo of the sack ] |
|                        |
|  Jasmine rice          |
|  [ 25 kg ]             |
|  ₱1,250.00 per sack    |
|  Wholesale price       |
|  [ Add to cart ]       |
+------------------------+
```

- The package weight is a bold tag on `--gold-100`, like a label on a sack.
- The price is the largest text on the card. The tier label ("Wholesale price" or "Retail price") sits under it.
- Low stock: "Only 8 left" in `--warning` with an icon.
- Out of stock: "Out of stock. Your order will wait for new stock." and the button says "Pre-order".
- Use real product names in all mockups and demo data: Jasmine, Dinorado, Sinandomeng, Premium well-milled. No lorem ipsum.

## 7. Components

Web uses shadcn/ui with Tailwind, themed with the tokens above. Mobile uses React Native Paper with a theme built from the same tokens.

- Buttons: primary, secondary (outlined), ghost, danger. A loading button shows a spinner and stays the same width.
- Forms: label above the input, helper text below. Errors appear below the field in `--danger` with an icon. Mark required fields.
- Dialogs: used for destructive or irreversible steps. The confirm button repeats the action ("Cancel order"), never "OK".
- Toasts: bottom right on web, top on mobile. Success and error only.
- Empty states: one sentence on what is missing and one action.
- StockBar: horizontal bar for stock level with a thin marker at the reorder point. Gold when at or below the marker.

Order status badges (icon, text and color together):

| Status | Label | Color |
| --- | --- | --- |
| awaiting_stock | Waiting for stock | warning |
| pending | Awaiting confirmation | info |
| confirmed | Confirmed | info |
| preparing | Being prepared | info |
| ready_for_pickup | Ready for pickup | success |
| out_for_delivery | Out for delivery | success |
| completed | Completed | success |
| cancelled | Cancelled | neutral gray |

## 8. DSS screens

- Show a persistent "Simulated data" badge on every DSS page while the database holds generated data.
- Forecast chart (Recharts): past demand as a solid `--ink-900` line, forecast as a dashed `--paddy-700` line. A forecast with low confidence is dashed gold with the label "Low confidence".
- Reorder recommendations table columns: Product, In stock, Days left, Reorder point, Suggested order, and an Accept button.
- Each recommendation row expands to "How this was calculated": average weekly demand, lead time, safety stock, stock on hand, open purchase orders.
- ABC analysis is a table with an A, B or C badge per product.
- Price trend: line chart of purchase cost against retail and wholesale price, with margin percent beside it.

## 9. Writing

- Sentence case. Plain words. Say "sack", not "unit".
- Buttons name the action: Confirm order, Verify payment, Receive delivery, Save changes. Not "Submit" or "OK".
- Keep the same word through a flow: the button says "Confirm order" and the toast says "Order confirmed".
- Errors say what happened and what to do next. They do not apologize. Example: "Payment proof is too large. Upload an image under 5 MB."
- Empty state example: "No orders yet. New orders will appear here."
- Formats: ₱1,250.00 for money, "25 kg" for weight, "Dec 16, 2026, 3:45 PM" for dates (Asia/Manila time).

## 10. Accessibility and motion

- Text contrast meets WCAG AA (4.5 to 1 for body text).
- Every input has a visible label. Everything works with a keyboard.
- Focus ring: 2 px `--paddy-700` with a 2 px offset, always visible.
- Layouts work down to 360 px wide.
- Motion only answers an action: dialogs, drawers, toasts, 150 to 200 ms. No entrance animations and no hover effects on every card.
- Respect `prefers-reduced-motion`.

## 11. Do not

- No gradients, decorative illustrations or emoji icons.
- No all-caps labels or letter-spaced eyebrow text above headings.
- No dashboards made of identical boxed cards.
- No hardcoded colors, fonts or spacing outside the tokens.
- No color-only status indicators.
