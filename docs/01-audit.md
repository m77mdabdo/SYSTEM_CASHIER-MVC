# 01 · Audit of the v0 codebase

Snapshot of the first version (April 2025) before the v1 redesign. Every finding below maps to a roadmap task in [07-roadmap.md](07-roadmap.md).

## What v0 does

A single-restaurant cashier for a food counter:

| Area | v0 behaviour |
|---|---|
| POS | Pick items, enter tendered cash, create an order with a daily code and queue number |
| Kitchen | Poll queued orders over AJAX, mark them served |
| Orders | List orders, print a receipt, delete an order |
| Master data | CRUD for categories, menu items and users |
| Auth | Login and self-registration |

Stack: native PHP, a hand-written MVC (front controller → controller → model → view), PDO, MySQL, AdminLTE + jQuery.

## Blocking defects (the app cannot run as shipped)

| # | Defect | Where |
|---|---|---|
| B1 | Code connects to `food_test`, the dump creates `ffos_db` | `src/public/Model.php` |
| B2 | Seeded passwords are MD5, login uses `password_verify` → nobody can log in | `database/ffos_db.sql` |
| B3 | View paths are built with `\` → views fail on Linux/macOS | `src/View.php` |
| B4 | Controller renders `Kitchen.php`, file is `kitchen.php` | `Controller/Kitchen.php` |
| B5 | `base_url` hard-coded to `localhost/project_mvc/...` | `src/public/index.php` |
| B6 | User CRUD writes `status` / `delete_flag`, columns do not exist | `Model/User.php` |
| B7 | Receipt loads one line item (`single()` instead of `resultSet()`) | `Model/Order.php` |

## Security findings

| # | Severity | Finding |
|---|---|---|
| S1 | Critical | No authentication on any route. `sess_auth.php` exists but is never included |
| S2 | Critical | SQL injection: `$id` interpolated in Category/Order queries, order items built from raw POST, `listed[]` in Kitchen |
| S3 | Critical | Prices and totals come from the browser, a cashier can sell at any price |
| S4 | High | Stored XSS: every view echoes data without escaping |
| S5 | High | No CSRF protection on any state-changing request |
| S6 | High | No roles enforced — the README's Admin/Kitchen roles do not exist in code |
| S7 | Medium | No session ID regeneration on login, no logout, no login throttling |
| S8 | Medium | `Access-Control-Allow-Origin: *` on the whole app |
| S9 | Medium | Money stored as `FLOAT` → rounding errors in totals |

## Design debt

- Routing by raw query string (`?controller/method/param`) with `call_user_func_array` on any public method.
- Models open a new persistent PDO connection per instance; no transactions — an order header can exist without items.
- Order code generation loops `SELECT` until it finds a free code: O(n) per order and racy under concurrency.
- ~2,500 vendored AdminLTE plugin files (87 MB) with ~10 actually used.
- Dead code: `src/public/classes/*` (mysqli, unused), commented-out duplicate `Order` model.
- No tests, no CI, no `.env`, no `.gitignore`, `vendor/` committed.
- README claims JWT, inventory and roles that are not implemented.

## Decision

Keep the idea and the native-PHP MVC approach (see [ADR-0001](adr/0001-native-php-mvc.md)), rebuild the kernel properly, and make the product multi-tenant so many restaurants can use one deployment.
