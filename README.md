# Restaurant POS

[![CI](https://github.com/m77mdabdo/SYSTEM_CASHIER-MVC/actions/workflows/ci.yml/badge.svg)](https://github.com/m77mdabdo/SYSTEM_CASHIER-MVC/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![MariaDB](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-10.4%2B%20%2F%208-003545)
![License](https://img.shields.io/badge/license-MIT-green)

**A multi-restaurant point of sale built on a hand-written PHP MVC framework.** Cashiers take orders on a touch screen, the kitchen sees them live, and owners see sales, VAT and best sellers. It is Arabic-first (RTL) and also runs in English. Receipts carry a ZATCA (Saudi e-invoicing) QR code.

> نظام نقاط بيع للمطاعم يدعم أكثر من مطعم على نفس النظام: كاشير باللمس، شاشة مطبخ مباشرة، تقارير مبيعات وضريبة، وفاتورة ضريبية مبسطة برمز QR متوافق مع هيئة الزكاة. الواجهة عربية أولًا مع دعم الإنجليزية.

![Point of sale](docs/screenshots/pos-ar.png)

## Features

| Area | What it does |
|---|---|
| **Point of sale** | Touch-first grid, category tabs and search, item notes, dine-in tables or takeaway, cash with quick amounts and change due, or card. Keyboard shortcuts (`/` search, `Ctrl+Enter` pay). Retrying after a network error never charges twice |
| **Kitchen display** | Live board (New → Preparing → Ready) with elapsed-time colours and an optional chime. One tap moves a ticket. Polls with ETag, so an idle screen costs one primary-key read |
| **Orders** | Daily order numbers per restaurant, filters, detail timeline, hand-over, cancellation with a reason (audited) |
| **Receipts** | 80 mm print layout, simplified tax invoice, ZATCA phase-1 TLV QR code |
| **Menu & tables** | Categories, items (prices in SAR stored as halalas), sold-out switch, audited price changes, dining tables with live occupancy |
| **Insights** | Dashboard vs. yesterday, sales report for any range (gross/net/VAT, by day, by hour, top items, by cashier), CSV export for Excel |
| **Staff & roles** | Owner / Manager / Cashier / Kitchen with a fixed permission matrix, owner protections, audit log |
| **Multi-tenant** | Any number of restaurants on one deployment. Each one signs up on its own, and its data is isolated by design and by tests |

| | |
|---|---|
| ![Kitchen display](docs/screenshots/kitchen-ar.png) | ![Dashboard](docs/screenshots/dashboard-ar.png) |
| ![Sales report](docs/screenshots/reports-en.png) | ![Receipt](docs/screenshots/receipt-en.png) |

## Engineering

The design is documented before the code. Everything lives in [`docs/`](docs/README.md), with diagrams that render on GitHub:

- [Architecture](docs/02-architecture.md): layers, modules, request lifecycle, SOLID in practice
- [Data model](docs/03-data-model.md): ERD, tenant-leading indexes, atomic order numbering, order state machine
- [Core flows](docs/04-flows.md): sequence diagrams for sign-up, login, placing an order, the kitchen feed and cancellation
- [Scalability](docs/05-scalability.md): load model for 1,000,000 users and 50,000 restaurants, and the decisions it drives
- [Security](docs/06-security.md) and the [review](docs/08-review.md): threat model, headers, permission matrix, and `EXPLAIN` results
- [Roadmap](docs/07-roadmap.md) and [ADRs](docs/README.md#architecture-decision-records)

Highlights:

- **Own MVC kernel:** router, middleware pipeline, DI container with autowiring, validator, view layouts, translator, error handler
- **Modular monolith:** `app/Modules/*` (Auth, Tenancy, Users, Catalog, Tables, Orders, Kitchen, Reports, Settings, Audit). Each module has Controller → Service → Repository, plus policies and domain enums
- **Money is integers:** VAT is computed once per order with half-up rounding, and subtotal + VAT always equals the total
- **Security:** strict CSP with no inline scripts, CSRF on every write, Argon2id, login throttling, tenant scoping in every query, audit trail, CSV formula-injection guard
- **Tests:** PHPUnit unit, integration and feature tests against a real MariaDB, plus PHPStan level 6, in CI on PHP 8.2 and 8.3

## Quick start

### XAMPP on macOS (one click)

1. Put the project in `htdocs/pos` and start **Apache** and **MySQL** in XAMPP.
2. Double-click `scripts/macos/setup-pos.command`. It creates the database, runs the migrations and can load demo data.
3. Open <http://localhost/pos>.

### Any server

```bash
composer install
cp .env.example .env          # set APP_URL and DB_* values
php bin/console migrate
php bin/console db:seed       # optional demo restaurant with two weeks of orders
```

Point the web server at `public/`. A project in a sub-folder (like `htdocs/pos`) also works, because the root `.htaccess` exposes only `public/`.

**Demo accounts** (after `db:seed`, password `Demo@12345`): `owner@demo.test`, `manager@demo.test`, `cashier@demo.test`, `kitchen@demo.test`.

## Tests

```bash
# needs a MariaDB/MySQL database named pos_test (see phpunit.xml)
composer test       # PHPUnit: unit + integration + feature
composer analyse    # PHPStan level 6
```

## Project structure

```
app/
  Core/        framework kernel (HTTP, DB, sessions, security, validation, views, i18n)
  Http/        global middleware and controllers
  Modules/     one folder per business module
config/        app, database, session
database/      SQL migrations and the demo seeder
lang/          ar / en translations
public/        front controller and assets (CSS, JS, fonts, icons)
resources/     views
tests/         Unit, Integration, Feature
docs/          architecture, data model, flows, scalability, security, roadmap
```

## History

The project started in April 2025 as a single-restaurant cashier (v0, kept in the git history). v1 rebuilds it as a multi-tenant product: [01-audit.md](docs/01-audit.md) explains what changed and why.

## License

MIT © Mohamed Abdo
