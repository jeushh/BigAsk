# Proposed RiceFlow architecture and tenant boundaries

The selected product direction requires private seller workspaces and a public marketplace. A shared PHP application and PostgreSQL schema are the current architecture proposal; the PHP framework and web integration remain open. Seller web and Flutter API requests should call shared business rules so stock and order behavior cannot diverge by client.

```mermaid
flowchart TD
  Web["Seller web workspace"] --> Auth{"Resolve active membership and permission"}
  Auth -->|Allowed| Service["Business-scoped services"]
  Auth -->|Denied| Deny["Deny"]
  Service --> DB[("PostgreSQL")]
  Service --> Reports["Private reports and DSS"]
  Flutter["Flutter marketplace"] --> Public["Published-field offer query"]
  Flutter --> Own{"Authenticated buyer owns order?"}
  Own -->|No| Deny
  Own -->|Yes| History["Personal order history"]
  Public --> Validate{"One active seller, current listing and price?"}
  Validate -->|No| Deny
  Validate -->|Yes| Service
  Reviewer["Platform reviewer"] --> Review["Application and seller status"]
  Review --> DB
```

Platform-wide privileges do not confer access to private business records. A public listing read uses an explicit field allowlist and does not expose exact balances, supplier costs, sales, orders, or forecasts. Buyer history is scoped to the authenticated buyer. Seller order queues are scoped to the seller business and assigned permissions.

## Application and publication proposal

```mermaid
flowchart TD
  A["Seller application"] --> R{"Authorized reviewer"}
  R -->|Reject| N["Record reason and decision"]
  R -->|Approve| B["Activate business and owner membership"]
  B --> L["Owner publishes listing"]
  L --> P["Public marketplace listing"]
  P --> S{"Seller active and listing published?"}
  S -->|No| H["Hide and block new orders"]
  S -->|Yes| C["Allow buyer selection"]
```

Manual application review is not approved behavior yet. Record reviewer, decision, reason, and time if adopted; make activation retry-safe. Decide how suspension handles open orders and holds.

## Enforcement locations

- Resolve user, active business membership, role, and permission on every private API request. Never trust a business ID, role, buyer ID, or total supplied by a client.
- Check that every child resource (product, listing, order, supplier, purchase, movement, report) belongs to the same business context as its parent.
- Bind buyer order reads and cancellation to the authenticated buyer, even when an order ID is guessed or enumerated.
- Scope asynchronous jobs, report exports, notifications, cache keys, search results, logs, and DSS inputs by business and intended audience.
- Recheck seller activation and listing publication at order creation, not only in cached catalog data.
- Keep PostgreSQL foreign keys and transaction boundaries as defense in depth, not a replacement for policy checks.

The proposed stock and state diagrams are in [BUSINESS_RULES.md](BUSINESS_RULES.md). The two-store scenario and role matrix are in [SPEC.md](SPEC.md).
