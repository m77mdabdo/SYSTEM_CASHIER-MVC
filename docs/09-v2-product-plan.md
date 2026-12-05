# 09 · v2 product plan: from a working POS to one a restaurant can run on

v1 is technically clean (tenant isolation, integer money, idempotent orders, tests), but a product review against how restaurants actually work found gaps that would stop a real restaurant on day one. v2 closes them.

## 1. Review findings

### Flows that do not match a real restaurant

| # | v1 behaviour | What a restaurant needs |
|---|---|---|
| F1 | Dine-in orders are paid when placed | Open a check on a table, send rounds to the kitchen, pay at the end |
| F2 | No shifts or cash drawer | Opening float, cash in/out, blind close with count, over/short, X and Z reports |
| F3 | Business day ends at midnight | Restaurants trade past midnight; the day ends at a configurable cut-off (default 04:00) |
| F4 | Every cashier signs in with email + password | Shared terminals: the manager pairs the device once, staff switch with a PIN |
| F5 | No sizes, extras, discounts, split or mixed payment, refunds | All of these are daily operations |
| F6 | The kitchen moves whole orders | Each item has its own status and kitchen station; tickets print per station; takeaway customers watch a call screen |
| F7 | Receipt printing through the browser dialog only | Auto-print flow and kitchen tickets (direct ESC/POS stays on the roadmap) |
| F8 | "▼70% vs yesterday" compares a part of today with all of yesterday | Compare with the same time yesterday |

### Interface

The v1 interface follows a generic template: dark sidebar, white cards with an icon on every stat, coloured pill badges, uppercase table headers, a gradient logo and a glowing blob on the sign-in page, and one warm accent spread over prices, buttons and charts. Swap the restaurant name for any other product and the screens would still fit, which means they have no identity.

### Speed

Every back-office click reloads the full page. The POS is fast but tied to the page. The local runner (`php -S`) is single-threaded.

## 2. Design direction

- **Product:** the counter, kitchen and back office of a restaurant, used by people on their feet and in a hurry.
- **Character:** calm, legible, quick to hit with a thumb.
- **World:** the counter: thermal receipt paper, the steel kitchen pass, ticket rails.
- **Moments:** colour and detail go only to the order total and the Pay action, the kitchen timers, and the sales chart. Everything else stays neutral.
- **Signature:** order numbers set like a receipt stub (large tabular digits on a perforated edge), used the same way on the POS, the kitchen board, the call screen and the printed receipt.

Rules: one neutral ramp (zinc), three text roles, one accent per restaurant (chosen in Settings, contrast-checked server-side), weights 400–600, sentence case, hairline borders, no gradients or glows, icons only where they carry meaning, 4px spacing grid, nested radii.

**Theming:** every user chooses *System / Light / Dark*. Every restaurant chooses its accent colour and uploads its logo. The theme is delivered as a cached stylesheet per restaurant (`/brand.css?v=…`), so the CSP stays strict.

## 3. Data model v2

```mermaid
erDiagram
    restaurants ||--o{ registers : has
    restaurants ||--o{ devices : pairs
    registers ||--o{ shifts : runs
    shifts ||--o{ cash_movements : records
    shifts ||--o{ payments : collects
    restaurants ||--o{ kitchen_stations : has
    kitchen_stations ||--o{ categories : "default station"
    restaurants ||--o{ modifier_groups : has
    modifier_groups ||--o{ modifiers : offers
    menu_items }o--o{ modifier_groups : "menu_item_modifier_groups"
    orders ||--|{ order_items : contains
    order_items ||--o{ order_item_modifiers : "chosen"
    orders ||--o{ payments : "paid / refunded by"

    orders {
        enum state "open | paid | void"
        int guests
        varchar customer_name
        int subtotal_minor
        int discount_minor
        int tax_minor
        int total_minor
        int paid_minor "payments − refunds"
        int version "optimistic lock"
    }
    order_items {
        enum status "new | sent | preparing | ready | served | void"
        smallint round "kitchen round"
        int station_id
        int unit_price_minor "base + modifiers"
    }
    payments {
        enum kind "payment | refund"
        enum method "cash | card"
        int amount_minor
        int tendered_minor
        int change_minor
        int shift_id
    }
    shifts {
        int opening_float_minor
        int expected_cash_minor
        int counted_cash_minor
        datetime closed_at
    }
    devices {
        char token_hash "sha256 of the pairing cookie"
        int register_id
        datetime revoked_at
    }
```

Money rules do not change: integer halalas, VAT computed once per order on the discounted amount, `subtotal + tax = total` always.

## 4. Core v2 flows

### Open check (dine-in)

```mermaid
sequenceDiagram
    actor W as Cashier / waiter
    participant P as POS app
    participant API as Orders API
    participant K as Kitchen
    W->>P: Tap table T4, 3 guests
    P->>API: POST /api/orders (open check)
    W->>P: Add 2 × Kabsa (large, extra rice), 3 × juice
    P->>API: POST /api/orders/{id}/items (version 1)
    W->>P: Send
    P->>API: POST /api/orders/{id}/send → round 1
    API->>K: items appear on Grill and Drinks stations
    W->>P: Later: add dessert, Send → round 2
    W->>P: Pay: split 2 ways, cash + card
    P->>API: POST /api/orders/{id}/payments × 2
    API-->>P: paid in full → check closed, table free
```

Every write carries the check's `version`; a stale version (two waiters on one table) gets `409` and the app reloads the check, so no one silently overwrites the other.

### Shift

Open with a counted float → sell → cash in/out with reasons → close: the cashier counts the drawer without seeing the expected amount (blind close), and the system records over/short. The X report is the live shift summary. The Z report is the closed-shift report, printable at 80 mm.

### Device pairing and PIN

An owner or manager pairs a browser as a terminal (name and register) and gets a long-lived, HttpOnly, revocable device cookie (only its SHA-256 is stored). On a paired device, the lock screen shows staff, and each one signs in with a 4–6 digit PIN, throttled per device. PIN sign-in is refused on unpaired devices.

### Manager approval

A cashier asks for a discount, a void after sending, or a refund. A manager enters their PIN on the same terminal, and the server issues a single-use approval valid for two minutes, recorded in the audit log.

### Kitchen

Items carry their category's station. The board can be filtered by station. Items move sent → preparing → ready, one by one or the whole ticket at once. Dine-in items are marked served; takeaway orders show on the public call screen (`/display/{token}`) as *Preparing* or *Ready*.

## 5. Delivery plan

| PR | Content |
|---|---|
| A | Design system v2, theming (System/Light/Dark + restaurant accent + logo), back office reworked, instant navigation |
| B | Business-day cut-off, registers, shifts, cash movements, X/Z reports |
| C | Device pairing, PIN sign-in, manager approvals |
| D | Kitchen stations, modifier groups, menu UI |
| E | Orders v2: open checks, rounds, discounts, item voids, split and mixed payments, refunds, optimistic locking |
| F | POS app v2, kitchen board v2 (per item, per station, tickets), call screen |
| G | PHP 8.1 support (runs on XAMPP Apache), CI matrix, docs, screenshots, safe local runner |

Each PR ships with tests and keeps CI green.
