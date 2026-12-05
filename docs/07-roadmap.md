# 07 · Roadmap and task specs

## How every feature is delivered

```mermaid
flowchart LR
    A[1. Study<br/>user need, edge cases] --> B[2. Design<br/>data, routes, permissions]
    B --> C[3. Impact<br/>modules touched, migrations, perf, security]
    C --> D[4. Build<br/>small commits, SOLID, no logic in controllers]
    D --> E[5. Test<br/>unit + integration + forbidden cases]
    E --> F[6. Review<br/>security checklist, N+1, indexes]
    F --> G[7. Merge<br/>PR, CI green]
```

Definition of done for every task: acceptance criteria met · tests written and green in CI · PHPStan clean · security checklist ([06-security.md](06-security.md)) ticked · docs updated.

Priority: **P0** blocks selling · **P1** needed for a real restaurant · **P2** improves operations.

---

## Phase 1 — Foundation

### T-01 · Project skeleton and tooling — P0
- **Goal:** a clean, reproducible project replacing v0's layout.
- **Files:** `composer.json`, `.env.example`, `.gitignore`, `phpunit.xml`, `phpstan.neon`, `public/index.php`, `.htaccess`
- **Requirements:** PSR-4 `App\` autoload; config from `.env`; v0 legacy code and 87 MB of vendored plugins removed.
- **Acceptance:** `composer install && composer test` runs on a fresh clone; app boots under `http://localhost/pos`.
- **Tests:** smoke test boots the application.
- **Depends on:** —

### T-02 · HTTP kernel and router — P0
- **Goal:** explicit route table instead of calling any public method from the query string.
- **Files:** `app/Core/Http/*`, `app/Core/Application.php`, `app/Core/Container.php`
- **Requirements:** method + path matching with `{id}` params, 404/405, route-level middleware, sub-folder base path.
- **Acceptance:** unknown routes → 404, wrong verb → 405, middleware runs in order.
- **Tests:** `RouterTest`, `KernelTest`.
- **Depends on:** T-01

### T-03 · Database connection and migrations — P0
- **Goal:** one shared PDO connection, transactions, versioned schema.
- **Files:** `app/Core/Database/*`, `bin/console`, `database/migrations/*`
- **Requirements:** emulated prepares off, exceptions on error, `transaction(callable)`, optional read connection, `migrate`, `migrate:fresh`, `seed`.
- **Acceptance:** fresh DB migrates idempotently; failed callback rolls back.
- **Tests:** `ConnectionTest` (rollback), `MigratorTest`.
- **Depends on:** T-01

### T-04 · Sessions, CSRF, security headers — P0
- **Files:** `app/Core/Session/*`, `app/Core/Security/*`, `app/Http/Middleware/*`
- **Requirements:** file + database session handlers, secure cookie flags, CSRF token on non-GET, headers from 06-security.
- **Acceptance:** POST without token → 419; headers present on every response.
- **Tests:** `CsrfTest`, `SecurityHeadersTest`, feature test for 419.
- **Depends on:** T-02

### T-05 · Validation, views, i18n, error handling — P0
- **Files:** `app/Core/Validation/*`, `app/Core/View/*`, `app/Core/I18n/*`, `app/Core/Exceptions/*`, `lang/ar.php`, `lang/en.php`
- **Requirements:** rule-based validator with Arabic/English messages, escaped templates with layouts, RTL/LTR switch, JSON vs HTML errors.
- **Acceptance:** invalid form → redirect back with errors and old input; API → 422 JSON.
- **Tests:** `ValidatorTest`, `TranslatorTest`, `ViewTest`.
- **Depends on:** T-02

## Phase 2 — Identity and tenancy

### T-06 · Multi-tenant schema — P0
- **Goal:** the schema in [03-data-model.md](03-data-model.md) with all indexes.
- **Acceptance:** migrations run on MariaDB 10.4+ and MySQL 8.
- **Tests:** integration suite migrates a fresh database before running.
- **Depends on:** T-03

### T-07 · Restaurant onboarding — P1
- **Goal:** a restaurant can sign up and start selling in minutes.
- **Files:** `Modules/Tenancy/*`, `views/auth/register.php`
- **Requirements:** restaurant + owner in one transaction, unique slug, default categories and tables, 3 sign-ups/hour/IP.
- **Acceptance:** after sign-up the owner lands on the dashboard of a ready-to-use restaurant.
- **Tests:** `OnboardingServiceTest` (rollback on duplicate email, slug uniqueness).
- **Depends on:** T-06, T-08

### T-08 · Authentication — P0
- **Files:** `Modules/Auth/*`, `Middleware/Authenticate.php`, `Middleware/RedirectIfAuthenticated.php`
- **Requirements:** login/logout, throttling, session regeneration, inactive users blocked, role-based landing page.
- **Acceptance:** 6th wrong attempt within 15 min → 429; deactivated user cannot log in.
- **Tests:** `AuthServiceTest`, `LoginFlowTest`, `RateLimiterTest`.
- **Depends on:** T-04, T-06

### T-09 · Staff, roles and permissions — P0
- **Files:** `Modules/Users/*`, `Middleware/Authorize.php`
- **Requirements:** CRUD staff within own restaurant, role → permission map, owner protections, audit role changes.
- **Acceptance:** permission matrix in 06-security holds for every route.
- **Tests:** `PermissionTest` (matrix), `UserServiceTest` (last owner, self-deactivation, manager vs owner).
- **Depends on:** T-08

## Phase 3 — Catalog

### T-10 · Categories — P0 · ### T-11 · Menu items — P0 · ### T-12 · Dining tables — P1
- **Files:** `Modules/Catalog/*`, `Modules/Tables/*`, views under `catalog/` and `tables/`
- **Requirements:** tenant-scoped CRUD, prices entered in SAR and stored in halalas, unique SKU / table name per restaurant, availability toggle, category delete blocked while it has items.
- **Acceptance:** another tenant's id → 404; duplicate SKU → validation error.
- **Tests:** `CategoryServiceTest`, `MenuItemServiceTest`, `TenantIsolationTest`.
- **Depends on:** T-09

## Phase 4 — Selling

### T-13 · Pricing and VAT — P0
- **Files:** `Core/Support/Money.php`, `Modules/Orders/Services/PriceCalculator.php`
- **Requirements:** integer math, VAT-inclusive and exclusive modes, rounding half-up per order.
- **Acceptance:** 3 × 11.50 SAR incl. 15 % → total 34.50, VAT 4.50, net 30.00.
- **Tests:** `MoneyTest`, `PriceCalculatorTest` (data provider of edge cases).
- **Depends on:** T-01

### T-14 · Order placement API — P0
- **Files:** `Modules/Orders/*`
- **Requirements:** flow §3 of [04-flows.md](04-flows.md): server-side prices, atomic numbering, idempotency, cash/card, dine-in/takeaway with table, single transaction, kitchen version bump.
- **Acceptance:** concurrent orders never share a number; replaying a request returns the same order; tampered prices are ignored.
- **Tests:** `OrderServiceTest` (integration), `OrderNumberGeneratorTest`.
- **Depends on:** T-11, T-12, T-13

### T-15 · POS screen — P0
- **Files:** `views/pos/index.php`, `public/assets/js/pos.js`, `public/assets/css/app.css`
- **Requirements:** category tabs, search, item grid, cart with qty/notes, order type + table, cash keypad with quick amounts, change due, keyboard shortcuts, works on a 10" tablet, RTL.
- **Acceptance:** a 3-item cash order takes ≤ 6 taps; double-tapping "Pay" creates one order.
- **Tests:** feature test for the JSON endpoint; manual checklist in PR.
- **Depends on:** T-14

### T-16 · Receipt with ZATCA QR — P1
- **Files:** `Modules/Orders/Services/ZatcaQr.php`, `views/orders/receipt.php`
- **Requirements:** TLV tags 1–5 base64, 80 mm print CSS, VAT number shown.
- **Acceptance:** QR decodes to the expected TLV bytes.
- **Tests:** `ZatcaQrTest` against a known vector.
- **Depends on:** T-14

### T-17 · Orders list, cancel, audit — P1
- **Files:** `Modules/Orders/Http/OrderController.php`, `Modules/Audit/*`
- **Requirements:** paginated list with filters (date, status), detail, cancel with reason (manager+), audit trail screen (owner).
- **Tests:** `OrderCancelTest` (cashier forbidden, completed order cannot be cancelled, audit row written).
- **Depends on:** T-14

## Phase 5 — Kitchen and insights

### T-18 · Kitchen display — P0
- **Requirements:** flow §4 of 04-flows: version + ETag/304, columns per status, elapsed-time colouring, one-tap advance.
- **Tests:** `KitchenFeedTest` (304 when unchanged, one items query), transition tests.
- **Depends on:** T-14

### T-19 · Dashboard — P1 · ### T-20 · Sales reports + CSV — P1
- **Requirements:** today's KPIs; date-range report (orders, gross, VAT, net, average ticket, by payment, by hour, top items) on the read connection; CSV export.
- **Tests:** `SalesReportServiceTest` with fixed fixtures; cancelled orders excluded.
- **Depends on:** T-14

### T-21 · Restaurant settings — P1
- **Requirements:** name, VAT number (15 digits starting and ending with 3), tax rate, inclusive pricing, timezone, receipt footer, default language. Owner only.
- **Tests:** `SettingsServiceTest`.
- **Depends on:** T-09

## Phase 6 — Ship

### T-22 · CI — P0
GitHub Actions: PHP 8.2/8.3 matrix, MariaDB service, `composer validate`, PHPUnit, PHPStan.

### T-23 · Security and performance review — P0
Run the checklist on every module; verify indexes with `EXPLAIN` on the hot queries; no N+1 in kitchen/orders/receipt.

### T-24 · Local install (XAMPP) and README — P0
One-click `scripts/macos/setup-pos.command`: creates the database, runs migrations and demo seed.

## Phase 7 — Next (planned, not started)

| Id | Feature | Why |
|---|---|---|
| N-01 | Item modifiers / add-ons (extra cheese, size) | Most menus need them |
| N-02 | Split and mixed payments, refunds | Real counters split bills |
| N-03 | Branches under one restaurant | Chains |
| N-04 | Inventory (recipes → stock deduction) | Cost control |
| N-05 | Redis session/cache/rate-limit drivers | Production topology |
| N-06 | Server-Sent Events for the kitchen | Instant tickets, fewer polls |
| N-07 | ESC/POS direct printing + cash drawer | No browser print dialog |
| N-08 | Offline-capable POS (PWA + sync queue) | Internet outages |
| N-09 | ZATCA phase 2 (Fatoora integration) | Legal requirement for e-invoicing |
| N-10 | Platform admin console (all tenants, billing) | Operating the SaaS |
| N-11 | Monthly partitioning + archiving job | Data growth (05-scalability) |
