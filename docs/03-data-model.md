# 03 · Data model

MariaDB 10.4+ / MySQL 8, InnoDB, `utf8mb4_unicode_ci`. Migrations live in `database/migrations/` and run with `php bin/console migrate`.

## Conventions

- **Tenant key everywhere.** Every business table has `restaurant_id` as the first column of its main indexes, so every tenant-scoped query is an index range scan and the data can later be sharded by restaurant (see [05-scalability.md](05-scalability.md)).
- **Money is an integer** in the smallest currency unit (halala for SAR): `*_minor INT UNSIGNED`. No floats anywhere ([ADR-0003](adr/0003-money-as-integer-minor-units.md)).
- **Times are UTC** (`DATETIME`). `business_date` is the order's date in the restaurant's own time zone, so "today's sales" in Riyadh does not shift at UTC midnight.
- **Snapshots on orders.** An order item copies the item name and unit price at the moment of sale. Editing or deleting a menu item never rewrites history.
- **No soft deletes.** Rows that history depends on are deactivated (`is_active = 0`) instead of deleted; menu items and tables can be deleted because orders keep snapshots (`ON DELETE SET NULL`).

## Entity–relationship diagram

```mermaid
erDiagram
    restaurants ||--o{ users : employs
    restaurants ||--o{ categories : has
    restaurants ||--o{ menu_items : sells
    restaurants ||--o{ dining_tables : has
    restaurants ||--o{ orders : receives
    restaurants ||--o{ order_counters : numbers
    restaurants ||--o{ audit_logs : records
    categories ||--o{ menu_items : groups
    orders ||--|{ order_items : contains
    menu_items |o--o{ order_items : "sold as (nullable)"
    dining_tables |o--o{ orders : "seated at (nullable)"
    users ||--o{ orders : "rang up"

    restaurants {
        int id PK
        varchar name
        varchar slug UK
        varchar vat_number "15 digits, ZATCA"
        char currency "SAR"
        smallint tax_rate_bps "1500 = 15%"
        bool prices_include_tax
        varchar timezone "Asia/Riyadh"
        char locale "ar | en"
        varchar receipt_footer
        bigint kitchen_version "bumped on every order change"
        bool is_active
    }
    users {
        int id PK
        int restaurant_id FK
        varchar name
        varchar email UK
        varchar password_hash "argon2id / bcrypt"
        enum role "owner | manager | cashier | kitchen"
        char locale
        bool is_active
        datetime last_login_at
    }
    categories {
        int id PK
        int restaurant_id FK
        varchar name
        smallint sort_order
        bool is_active
    }
    menu_items {
        int id PK
        int restaurant_id FK
        int category_id FK
        varchar sku "unique per restaurant"
        varchar name
        varchar description
        int price_minor
        bool is_available
        smallint sort_order
    }
    dining_tables {
        int id PK
        int restaurant_id FK
        varchar name "unique per restaurant"
        tinyint seats
        bool is_active
    }
    order_counters {
        int restaurant_id PK
        date business_date PK
        int last_number
    }
    orders {
        bigint id PK
        int restaurant_id FK
        date business_date
        int number "daily sequence per restaurant"
        enum type "dine_in | takeaway"
        int dining_table_id FK "nullable"
        enum status "pending | preparing | ready | completed | cancelled"
        enum payment_method "cash | card"
        int subtotal_minor "excl. VAT"
        int tax_minor
        int total_minor "incl. VAT"
        int paid_minor
        int change_minor
        smallint tax_rate_bps "rate used, frozen"
        char idempotency_key "UUID from the terminal"
        int cashier_id FK
        datetime placed_at
        datetime preparing_at
        datetime ready_at
        datetime completed_at
        datetime cancelled_at
        varchar cancel_reason
    }
    order_items {
        bigint id PK
        int restaurant_id FK
        bigint order_id FK
        int menu_item_id FK "nullable"
        varchar name "snapshot"
        int unit_price_minor "snapshot"
        smallint quantity
        int line_total_minor
        varchar note
    }
    audit_logs {
        bigint id PK
        int restaurant_id FK
        int user_id FK
        varchar action "order.cancelled, user.role_changed …"
        varchar subject_type
        bigint subject_id
        json meta
        varchar ip
        datetime created_at
    }
```

Infrastructure tables: `migrations`, `sessions` (database session driver), `rate_limits` (login throttling).

## Indexes and the query each one serves

| Table | Index | Serves |
|---|---|---|
| users | `UNIQUE(email)` | login lookup |
| users | `(restaurant_id, role)` | staff list |
| categories | `(restaurant_id, is_active, sort_order)` | POS category bar |
| menu_items | `UNIQUE(restaurant_id, sku)` | duplicate-SKU guard |
| menu_items | `(restaurant_id, category_id, is_available)` | POS grid, price lookup |
| dining_tables | `UNIQUE(restaurant_id, name)` | duplicate guard |
| orders | `UNIQUE(restaurant_id, business_date, number)` | receipt number integrity |
| orders | `UNIQUE(restaurant_id, idempotency_key)` | double-submit protection |
| orders | `(restaurant_id, status, placed_at)` | kitchen feed, open orders |
| orders | `(restaurant_id, placed_at)` | order list, reports by range |
| order_items | `(order_id)` | receipt, kitchen ticket (one `IN (...)` query, no N+1) |
| order_items | `(restaurant_id, menu_item_id)` | top-selling items report |
| audit_logs | `(restaurant_id, created_at)` | audit trail screen |

## Order numbering without races

v0 looped `SELECT … WHERE code = ?` until it found a free code. v1 allocates the next daily number in one atomic statement:

```sql
INSERT INTO order_counters (restaurant_id, business_date, last_number)
VALUES (:restaurant, :date, LAST_INSERT_ID(1))
ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1);
SELECT LAST_INSERT_ID();
```

The row lock lives only for the order transaction, contention is per restaurant per day, and `UNIQUE(restaurant_id, business_date, number)` is the safety net.

## Order state machine

```mermaid
stateDiagram-v2
    [*] --> pending: cashier places order (paid)
    pending --> preparing: kitchen starts
    preparing --> ready: kitchen finishes
    ready --> completed: handed to customer
    pending --> cancelled: manager cancels (reason)
    preparing --> cancelled: manager cancels (reason)
    completed --> [*]
    cancelled --> [*]
```

Transitions are defined once in `Orders\Domain\OrderStatus::canTransitionTo()`; any other move throws `InvalidOrderTransition` (HTTP 422). Cancelling is audited.
