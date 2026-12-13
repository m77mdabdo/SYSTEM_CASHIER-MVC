<div align="center">

# Restaurant POS

**A multi-restaurant point of sale for table service and counter sales, built on a hand-written PHP MVC framework.**

Counter · Tables · Kitchen display · Shifts and cash drawer · VAT invoices with ZATCA QR · Arabic-first, also in English

[![CI](https://github.com/m77mdabdo/SYSTEM_CASHIER-MVC/actions/workflows/ci.yml/badge.svg)](https://github.com/m77mdabdo/SYSTEM_CASHIER-MVC/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![MySQL](https://img.shields.io/badge/MariaDB%2010.4%2B%20%2F%20MySQL%208-003545)
![PHPStan](https://img.shields.io/badge/PHPStan-level%206-4b5563)
![License](https://img.shields.io/badge/license-MIT-green)

</div>

> نظام نقاط بيع للمطاعم يخدم أكثر من مطعم على نفس النظام: كاشير باللمس بملء الشاشة، طاولات تبقى مفتوحة حتى الدفع، شاشة مطبخ مباشرة لكل محطة، ورديات ودرج نقدية بجرد أعمى، دفع مقسّم نقدًا وبطاقة، خصومات وإلغاءات بموافقة المدير برمز PIN، وفاتورة ضريبية مبسطة برمز QR متوافق مع هيئة الزكاة والضريبة والجمارك. الواجهة عربية أولًا مع دعم كامل للإنجليزية والوضع الداكن.

![Point of sale — a dine-in order with modifiers](docs/screenshots/pos-order.png)

## Contents

- [What it does](#what-it-does)
- [Screenshots](#screenshots)
  - [Refunds, inventory, customers, offline and printing](#refunds-inventory-customers-offline-and-printing)
- [System design](#system-design)
- [Engineering decisions](#engineering-decisions)
- [Tech stack](#tech-stack)
- [Getting started](#getting-started)
- [Tests and quality](#tests-and-quality)
- [Project structure](#project-structure)
- [Documentation](#documentation)

## What it does

| Area | Capabilities |
|---|---|
| **Counter (POS)** | Full-screen touch app: colour-coded category rail, search (`/`), item tiles, modifiers with min/max rules (size, extras, "without"), line notes, takeaway or dine-in with table, guests and customer name. Retrying after a network drop never charges twice. |
| **Table service** | Orders go to the kitchen unpaid and stay open on the **tables floor** (number, minutes open, guests, running total). More rounds can be added; a bill can be printed before payment. **Open orders** lists every unpaid ticket. |
| **Payments** | Payment screen with keypad and quick notes. Cash, card or **split** across both, change shown live. Card pays an exact amount; cash covers the rest. |
| **Discounts and voids** | Percent or amount discounts (taken before VAT) and voided lines with a reason. A cashier without the permission asks a manager, who approves with their PIN on the same screen; both names go to the audit log. |
| **Kitchen display** | Live board (New → Preparing → Ready) with elapsed-time colours, rounds, modifiers and notes, optional chime. Each screen can follow one **station** (hot kitchen, cold bar…). Idle screens cost one primary-key read per poll (ETag / 304). |
| **Refunds** | Refund a whole order or chosen items and quantities, at their share of what was paid (discount and VAT as on the invoice). Paid orders, including finished ones, can be refunded: cash from the drawer of the device doing it, the card part back to the card. A refund counts in the shift that paid it out, so closed shifts never change afterwards. |
| **Offline sales** | When the connection drops, paid counter sales (with discounts) are kept on the device with their real time, a provisional receipt with the ZATCA QR prints from the POS, and the sale is sent when the connection is back, under the same idempotency key, so a sale the server already received is never recorded twice. |
| **Inventory** | Ingredients in g, ml or pieces, a recipe per menu item and per option (extra cheese adds, "no onions" takes away), deliveries, waste and counts. Paid orders take their recipe out of stock; a refund before cooking puts it back. Low-stock alerts on the dashboard. |
| **Customers** | The cashier types a phone number: a regular is recognised (name, visits, notes) or saved with the order. Managers see each customer's history and spend. |
| **Shifts and cash** | Per-register shifts: opening float, paid in / paid out with reasons, **blind close** (the cashier counts without seeing the expected amount), over/short recorded. Printable **X** (mid-shift) and **Z** (closed) reports. |
| **Devices and PIN** | A manager pairs a counter tablet once; staff then switch user on it with a 4–6 digit PIN. Devices can be linked to a register and unpaired at any time. |
| **Menu** | Categories routed to kitchen stations, items with SKU and sold-out switch, modifier groups and options, audited price changes, dining tables. |
| **Insights** | Dashboard compared with the same time yesterday, sales report for any range (gross, net, VAT, by day, by hour, top items, by cashier, cash vs card), shift history, CSV export. |
| **Invoices** | 80 mm or 58 mm receipt, simplified tax invoice with ZATCA phase-1 TLV QR, issued at payment time. Credit note for every refund. |
| **Receipt printer** | Connect a USB or serial ESC/POS printer once from the POS (Chrome or Edge, Web Serial). Receipts print straight to it as an image, so Arabic prints correctly on any model. The paper is cut and the cash drawer opens on cash payments; opening it without a sale is logged. Without a printer, the browser print window is used. |
| **Accounts** | "Forgot password" by email (one-time link for one hour). Changing a password signs out every other device. |
| **Business day** | The trading day ends at a configurable hour (default 04:00), so late-night service stays on one date. |
| **Multi-tenant** | Any number of restaurants on one deployment, each with its own staff, menu, accent colour and logo. Data is isolated in every query and checked by tests. |
| **Roles** | Owner, Manager, Cashier, Kitchen with a fixed permission matrix ([security doc](docs/06-security.md#roles-and-permissions)). |
| **Themes** | Each user picks light, dark or match-the-device. Arabic (RTL) and English throughout. |

## Screenshots

<table>
<tr>
<td width="50%"><img src="docs/screenshots/pos-tables.png" alt="Tables floor"><br><sub><b>Tables floor</b> — occupied tables with ticket number, minutes open, guests and total</sub></td>
<td width="50%"><img src="docs/screenshots/pos-payment.png" alt="Split payment"><br><sub><b>Payment</b> — keypad, quick notes, card + cash split with change</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/pos-modifiers.png" alt="Modifiers"><br><sub><b>Modifiers</b> — size (exactly one), extras (up to three), "without"</sub></td>
<td><img src="docs/screenshots/pos-ticket-dark.png" alt="Open ticket in dark mode"><br><sub><b>Open ticket</b> — rounds already sent, void per line, dark theme</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/kitchen-dark.png" alt="Kitchen display"><br><sub><b>Kitchen display</b> — live columns, ageing colours, station filter</sub></td>
<td><img src="docs/screenshots/lock-pin.png" alt="PIN sign-in"><br><sub><b>Lock screen</b> — switch user on a paired device with a PIN</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/dashboard.png" alt="Dashboard"><br><sub><b>Dashboard</b> — today vs. the same time yesterday, low-stock alerts</sub></td>
<td><img src="docs/screenshots/reports-en.png" alt="Sales report"><br><sub><b>Sales report</b> — any range, VAT, by day and hour, CSV export</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/shift-x.png" alt="Shift"><br><sub><b>Shift</b> — paid in / out and blind close</sub></td>
<td><img src="docs/screenshots/modifiers.png" alt="Modifier setup"><br><sub><b>Menu setup</b> — modifier groups with min/max rules and prices</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/devices.png" alt="Devices and registers"><br><sub><b>Devices and registers</b> — pair a tablet, link it to a cash drawer</sub></td>
<td><img src="docs/screenshots/receipt.png" alt="Receipt" width="60%"><br><sub><b>Receipt</b> — simplified tax invoice with ZATCA QR</sub></td>
</tr>
</table>

### Refunds, inventory, customers, offline and printing

**Refunds by item.** Pick the items and quantities that go back and how (cash or card). Each item is refunded at its share of what was paid, so an order discount and VAT apply exactly as on the invoice; the last refund takes what is left and closes the order. Every refund prints as a credit note, and the cash leaves the drawer of the shift that pays it.

<table>
<tr>
<td width="50%"><img src="docs/screenshots/refund-items.png" alt="Refund items"><br><sub><b>Refund items</b> — quantity per line, cash or card, reason</sub></td>
<td width="50%"><img src="docs/screenshots/order-refund.png" alt="Order after a refund"><br><sub><b>Order</b> — refunded quantity per line and every refund with its credit note</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/credit-note.png" alt="Credit note"><br><sub><b>Credit note</b> — refers to the original invoice, VAT shown</sub></td>
<td></td>
</tr>
</table>

**Inventory.** Ingredients in grams, millilitres or pieces, a recipe for every menu item and for every option (extra cheese adds, "no onions" takes away). A paid order takes its ingredients out of stock; a refund before cooking puts them back. Deliveries, waste and counts keep a history with the balance after each change.

<table>
<tr>
<td width="50%"><img src="docs/screenshots/inventory.png" alt="Inventory"><br><sub><b>Inventory</b> — stock on hand, value at cost, low-stock flags</sub></td>
<td width="50%"><img src="docs/screenshots/ingredient.png" alt="Ingredient history"><br><sub><b>Ingredient</b> — every sale, delivery and refund with the balance after it</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/recipe.png" alt="Item recipe"><br><sub><b>Recipe</b> — what one portion uses</sub></td>
<td><img src="docs/screenshots/modifier-recipe.png" alt="Option recipe"><br><sub><b>Option</b> — "Large" adds 50 g of meat</sub></td>
</tr>
</table>

**Customers.** The cashier types a phone number: a regular is recognised with their name, visit count and notes, a new one is saved with the order. Managers see each customer's orders and spend (refunds taken off).

<table>
<tr>
<td width="50%"><img src="docs/screenshots/pos-customer.png" alt="Customer at the POS"><br><sub><b>At the POS</b> — "Returning · 1 visit", name filled in</sub></td>
<td width="50%"><img src="docs/screenshots/customer.png" alt="Customer page"><br><sub><b>Customer</b> — visits, spend, average and order history</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/customers.png" alt="Customers"><br><sub><b>Customers</b> — search by name or phone</sub></td>
<td></td>
</tr>
</table>

**Offline and printing.** With no connection, a paid counter sale (discount included) is kept on the device with its real time, a provisional invoice with the ZATCA QR prints from the POS itself, and the sale is sent when the connection is back. A USB or serial receipt printer connects once from the POS: receipts print straight to it as an image (Arabic prints correctly on any model), the paper is cut and the cash drawer opens on cash payments.

<table>
<tr>
<td width="50%"><img src="docs/screenshots/pos-offline.png" alt="Offline sale"><br><sub><b>Offline sale</b> — saved on the device, change to give, print the receipt; the top bar counts sales waiting to be sent</sub></td>
<td width="50%"><img src="docs/screenshots/printer.png" alt="Receipt printer"><br><sub><b>Receipt printer</b> — connect, baud rate, cut, cash drawer, test print</sub></td>
</tr>
<tr>
<td align="center"><img src="docs/screenshots/thermal-receipt.png" alt="Printed receipt" width="300"><br><sub><b>Printed receipt</b> — the exact image sent to an 80 mm ESC/POS printer, decoded back from the bytes</sub></td>
<td align="center"><img src="docs/screenshots/offline-receipt.png" alt="Offline receipt" width="300"><br><sub><b>Offline receipt</b> — provisional invoice with the same QR the server will issue</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/settings-printer.png" alt="Printer settings"><br><sub><b>Settings</b> — 58 or 80 mm paper, print after every payment</sub></td>
<td><img src="docs/screenshots/forgot-password.png" alt="Forgot password"><br><sub><b>Forgot password</b> — one-time link by email, valid for an hour</sub></td>
</tr>
</table>

## System design

### Context

```mermaid
flowchart LR
    subgraph Restaurant["A restaurant"]
        POS["Counter tablet<br/>POS app"]
        KDS["Kitchen screens<br/>one per station"]
        BO["Back office<br/>owner / manager"]
        PRN["Receipt printer<br/>80 mm"]
    end
    subgraph Platform["Restaurant POS (one deployment, many restaurants)"]
        WEB["Web server<br/>Apache / Nginx + PHP-FPM"]
        APP["PHP application<br/>modular monolith"]
        DB[("MySQL / MariaDB<br/>primary")]
        RR[("Read replica<br/>reports, optional")]
    end
    POS -- "JSON over HTTPS" --> WEB
    KDS -- "poll with ETag / 304" --> WEB
    BO -- "HTML forms" --> WEB
    POS -. "browser print" .-> PRN
    WEB --> APP
    APP --> DB
    APP -. "read-only queries" .-> RR
    DB -. "replication" .-> RR
```

### Inside the application

Every request passes the same pipeline; each business module owns its routes, controllers, services, repositories and domain objects.

```mermaid
flowchart TB
    REQ(["HTTP request"]) --> FC["public/index.php<br/>front controller"]
    FC --> K["Kernel"]
    subgraph MW["Middleware pipeline"]
        direction LR
        M1["Security headers<br/>strict CSP"] --> M2["Session"] --> M3["Locale"] --> M4["CSRF"] --> M5["Authenticate<br/>sets tenant"] --> M6["Authorize<br/>permission"]
    end
    K --> MW --> R["Router<br/>typed params"]
    R --> C["Controller<br/>validate input"]
    C --> S["Service<br/>business rules, transaction"]
    S --> REPO["Repository<br/>SQL scoped by restaurant_id"]
    REPO --> DB[("Database")]
    S --> AUD["Audit log"]
    C --> V["View / JSON"]
    V --> RES(["HTTP response"])
```

| Module | Responsibility |
|---|---|
| `Auth` | Password sign-in with throttling, PIN sign-in, manager approvals |
| `Tenancy` | Restaurants, business-day rules, tenant context |
| `Users` | Staff, roles and permissions, profile, theme, PIN |
| `Terminals` | Registers (cash drawers), paired devices, lock screen |
| `Shifts` | Opening float, paid in / out, blind close, X / Z reports |
| `Catalog` | Categories, items, modifier groups, kitchen stations |
| `Tables` | Dining tables and live occupancy |
| `Orders` | Placing, open tickets and rounds, voids, discounts, split payment, receipts |
| `Kitchen` | Kitchen feed, status moves, station filter |
| `Reports` | Dashboard, sales report, CSV export |
| `Settings`, `Branding` | Restaurant profile, VAT, accent colour, logo |
| `Audit` | Who did what, with before/after details |

### Data model

```mermaid
erDiagram
    RESTAURANTS ||--o{ USERS : employs
    RESTAURANTS ||--o{ CATEGORIES : has
    RESTAURANTS ||--o{ DINING_TABLES : has
    RESTAURANTS ||--o{ REGISTERS : has
    RESTAURANTS ||--o{ ORDERS : takes
    KITCHEN_STATIONS ||--o{ CATEGORIES : prepares
    CATEGORIES ||--o{ MENU_ITEMS : groups
    MENU_ITEMS }o--o{ MODIFIER_GROUPS : offers
    MODIFIER_GROUPS ||--o{ MODIFIERS : contains
    REGISTERS ||--o{ DEVICES : "linked to"
    REGISTERS ||--o{ SHIFTS : runs
    SHIFTS ||--o{ CASH_MOVEMENTS : records
    SHIFTS ||--o{ ORDERS : "paid in"
    DINING_TABLES ||--o{ ORDERS : seats
    ORDERS ||--|{ ORDER_ITEMS : contains

    ORDERS {
        int restaurant_id
        date business_date
        int number "daily, per restaurant"
        enum status "pending, preparing, ready, completed, cancelled"
        enum payment_status "unpaid, paid"
        int total_minor "halalas"
        int cash_minor
        int card_minor
        int discount_minor
        int version "optimistic lock"
        uuid idempotency_key
    }
    ORDER_ITEMS {
        int round
        int unit_price_minor "snapshot"
        json modifiers "snapshot"
        int station_id "snapshot"
        datetime voided_at
    }
    SHIFTS {
        int opening_float_minor
        int expected_cash_minor
        int counted_cash_minor
        int open_register_id "unique while open"
    }
```

Every table carries `restaurant_id`, and every index starts with it. Names, prices, modifiers and the kitchen station are copied onto each order line, so editing the menu never changes past orders.

### Order lifecycle

The kitchen status and the payment status move independently: a table is served before it pays; a takeaway pays before it is cooked.

```mermaid
stateDiagram-v2
    direction LR
    [*] --> Pending: placed (paid now or open ticket)
    Pending --> Preparing: kitchen starts
    Preparing --> Ready: kitchen done
    Ready --> Completed: handed over / served
    Completed --> Pending: new round on an open table
    Ready --> Pending: new round on an open table
    Preparing --> Pending: new round on an open table
    Pending --> Cancelled: with reason
    Preparing --> Cancelled: with reason
    Completed --> [*]
    Cancelled --> [*]
```

### Table service, end to end

```mermaid
sequenceDiagram
    autonumber
    actor W as Waiter (tablet)
    participant API as POS API
    participant DB as Database
    participant K as Kitchen screen
    actor M as Manager
    W->>API: POST /pos/orders (table T3, items, no payment)
    API->>DB: price lines from DB, number the order, insert (version 1)
    K->>API: GET /kitchen/feed (If-None-Match)
    API-->>K: 200 new ticket (then 304 while nothing changes)
    W->>API: POST /pos/tickets/{id}/items {version 1}
    API->>DB: add round 2 if version still 1 → version 2
    W->>API: POST /pos/tickets/{id}/discount 10% {version 2}
    API-->>W: 422 approval required (cashier lacks permission)
    M->>W: picks name, types PIN
    W->>API: same request + approval {user, PIN}
    API->>DB: discount before VAT, audit (by, approved_by) → version 3
    W->>API: POST /pos/tickets/{id}/pay {card 60, cash 55} {version 3}
    API->>DB: settle: card exact, cash covers the rest, change → paid, shift_id
    API-->>W: receipt URL (now a tax invoice with ZATCA QR)
```

## Engineering decisions

| Concern | Decision |
|---|---|
| **Framework** | A small kernel written for this project (router, middleware, DI container with autowiring, validator, views, translator, error handler) instead of a full framework: fast to boot, nothing hidden. See [ADR 0001](docs/adr/0001-native-php-mvc.md). |
| **Multi-tenancy** | One database, `restaurant_id` on every row; the tenant comes only from the signed-in user, never from input. Tests prove another restaurant's data is unreachable. [ADR 0002](docs/adr/0002-shared-database-multi-tenancy.md) |
| **Money** | Integer halalas everywhere. VAT is computed once per order with half-up rounding, after discounts, so subtotal + VAT always equals the total. [ADR 0003](docs/adr/0003-money-as-integer-minor-units.md) |
| **Prices** | The browser sends ids and quantities only. Item and modifier prices are read from the database inside the transaction. |
| **Double charges** | Each new order carries an idempotency key with a unique index: a retried request returns the original order, even if two copies race. |
| **Concurrent edits** | Open tickets carry a version. A second device editing the same table gets 409 and reloads instead of overwriting. |
| **Order numbers** | Daily per restaurant, from an atomic counter (`INSERT … ON DUPLICATE KEY UPDATE LAST_INSERT_ID(n + 1)`): no gaps from races, no locks held. |
| **Cash drawer** | At most one open shift per register, enforced by a unique key that is set only while the shift is open. The close locks the shift row so cash moves cannot interleave. |
| **Kitchen updates** | Versioned polling with ETag: an unchanged board costs one primary-key read and a 304. [ADR 0004](docs/adr/0004-kitchen-polling-with-etag.md) |
| **Security** | Strict CSP with no inline script, CSRF on every write, Argon2id passwords, throttled password and PIN sign-in, device tokens stored only as SHA-256, session rotation, audit trail, CSV formula-injection guard, upload sniffing. [Security doc](docs/06-security.md) |
| **Scale** | Stateless app servers (database sessions), tenant-leading indexes, optional read replica for reports, no N+1 queries. The load model for 1,000,000 users and 50,000 restaurants is in [05-scalability](docs/05-scalability.md). |

## Tech stack

| Layer | Choice |
|---|---|
| Language | PHP 8.2+ (strict types), no framework |
| Database | MariaDB 10.4+ or MySQL 8, InnoDB, utf8mb4 |
| Front end | Server-rendered views, vanilla JavaScript (no build step), hand-written CSS design system with light and dark themes |
| Libraries | `vlucas/phpdotenv`, `chillerlan/php-qrcode` |
| Quality | PHPUnit 11 (unit, integration, feature), PHPStan level 6, GitHub Actions on PHP 8.2 and 8.3 with MariaDB |

## Getting started

### macOS with XAMPP (one click)

1. Put the project in `htdocs/pos` and start **MySQL** in the XAMPP manager.
2. Double-click `scripts/macos/setup-pos.command`. It finds PHP 8.2+ (XAMPP's, or Homebrew's if XAMPP ships an older one), creates the `pos` database, applies migrations and offers to load the demo restaurant. It never deletes data, so you can run it again after every update.
3. It opens the app: `http://localhost/pos` when XAMPP's Apache can run it, otherwise `http://127.0.0.1:8090`.

`scripts/macos/reset-demo.command` wipes the local database and reloads the demo restaurant (it asks you to type `RESET` first).

### Hostinger (shared hosting)

`scripts/build-release.sh` builds the zip to upload (production dependencies only) and an `install.sql` for plans without SSH. Step by step, including SSL, `.env`, the database and updates: [docs/10-deploy-hostinger.md](docs/10-deploy-hostinger.md). After uploading, `php bin/console check` confirms the server is ready.

After the first install, a push to `main` deploys on its own: when CI passes, `.github/workflows/deploy.yml` uploads the release over SSH (rsync) or FTP, keeping the server's `.env` and `storage/`. Database migrations run only when started by hand. Setup: [Automatic deploys from GitHub](docs/10-deploy-hostinger.md#automatic-deploys-from-github).

### Any server

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env            # set APP_URL and DB_*; APP_DEBUG=false in production
php bin/console migrate
php bin/console db:seed         # optional: demo restaurant with two weeks of orders
```

Point the web server at `public/`. A project in a sub-folder (like `htdocs/pos`) also works, because the root `.htaccess` exposes only `public/`.

### Demo accounts

After `db:seed`, every account uses the password `Demo@12345` and the terminal PIN `2468`.

| Account | Role | Lands on |
|---|---|---|
| `owner@demo.test` | Owner | Dashboard |
| `manager@demo.test` | Manager | Dashboard |
| `cashier@demo.test` | Cashier | POS |
| `kitchen@demo.test` | Kitchen | Kitchen display |

To try PIN sign-in, sign in as the manager, open **Devices**, pair the browser, then use **Switch user** in the sidebar.

## Tests and quality

```bash
# needs a MariaDB/MySQL database named pos_test (see phpunit.xml)
composer test       # PHPUnit: unit + integration + feature
composer analyse    # PHPStan level 6
```

The integration and feature suites run against a real database and cover, among others: pricing and VAT, idempotent ordering, open tickets with version conflicts, split payments, manager-PIN approvals, blind shift close, kitchen station filtering, the permission matrix and cross-restaurant isolation for every module.

## Project structure

```
app/
  Core/            kernel: HTTP, routing, DI, database, sessions, security, validation, views, i18n
  Http/            global middleware and routes
  Modules/         one folder per business module
    Orders/          Domain/ Http/ Repositories/ Services/ routes.php
    ...
bin/console        migrate, migrate:fresh, db:seed
config/            app, database, session
database/          SQL migrations and the demo seeder
docs/              architecture, data model, flows, scalability, security, ADRs, screenshots
lang/              ar / en
public/            front controller, CSS, JS, fonts, icons
resources/views/   layouts, pages, partials
scripts/macos/     one-click local setup and demo reset
tests/             Unit, Integration, Feature
```

## Documentation

The design is written down before the code. Everything is in [`docs/`](docs/README.md), with diagrams that render on GitHub:

| Doc | What it answers |
|---|---|
| [Architecture](docs/02-architecture.md) | Layers, modules, request lifecycle, SOLID in practice |
| [Data model](docs/03-data-model.md) | ERD, indexes, order numbering, state machine |
| [Core flows](docs/04-flows.md) | Sign-up, login, ordering, kitchen feed, cancellation, devices and shifts, open tickets |
| [Scalability](docs/05-scalability.md) | Load model and the decisions it drives |
| [Security](docs/06-security.md) | Threat model, headers, permission matrix, PINs and devices, review checklist |
| [Review](docs/08-review.md) | Security checklist results and `EXPLAIN`-based performance review |
| [Product plan v2](docs/09-v2-product-plan.md) | How the counter, tables, shifts and kitchen were redesigned |
| [Deploying to Hostinger](docs/10-deploy-hostinger.md) | Release package, hPanel setup, database with or without SSH, updates, recovery |

## History

The project started in April 2025 as a single-restaurant cashier (v0, kept in the git history). v1 rebuilt it as a multi-tenant product ([why](docs/01-audit.md)); v2 added table service, shifts, devices and the full-screen counter app.

## License

MIT © Mohamed Abdo
