# 02 · Architecture

## 1. System context

Who uses the system and what it talks to.

```mermaid
flowchart LR
    owner([Owner / Manager])
    cashier([Cashier])
    kitchen([Kitchen staff])
    guest([Customer])

    subgraph POS["Restaurant POS (SaaS, multi-tenant)"]
        app[Web application]
    end

    printer[[Receipt printer<br/>80 mm thermal]]
    zatca[(ZATCA-compliant<br/>receipt QR)]

    owner -- "menu, staff, tables, reports, settings" --> app
    cashier -- "takes orders, collects payment" --> app
    kitchen -- "sees tickets, moves status" --> app
    app -- "browser print" --> printer
    app -- "TLV QR on every receipt" --> zatca
    guest -. "scans QR on receipt" .-> zatca
```

One deployment serves many restaurants (tenants). Every row of business data carries a `restaurant_id`, and every query is scoped by it (see [ADR-0002](adr/0002-shared-database-multi-tenancy.md)).

## 2. Containers (production topology)

```mermaid
flowchart TB
    subgraph Clients
        b1[POS terminal<br/>browser / tablet]
        b2[Kitchen display<br/>browser / TV]
        b3[Back office<br/>browser]
    end

    cdn[CDN<br/>static assets, fonts]
    lb[Load balancer<br/>TLS termination]

    subgraph App["Stateless app tier (N × PHP-FPM + Nginx)"]
        a1[app-1]
        a2[app-2]
        a3[app-n]
    end

    redis[(Redis<br/>sessions · cache · rate limits)]
    subgraph DB["MariaDB / MySQL"]
        primary[(Primary<br/>writes)]
        replica[(Read replicas<br/>reports)]
    end
    worker[Worker<br/>reports · exports · archiving]
    obj[(Object storage<br/>menu images, exports)]

    b1 & b2 & b3 --> cdn
    b1 & b2 & b3 --> lb
    lb --> a1 & a2 & a3
    a1 & a2 & a3 --> redis
    a1 & a2 & a3 --> primary
    a1 & a2 & a3 -. "reports" .-> replica
    primary -- "async replication" --> replica
    worker --> replica
    worker --> obj
    a1 & a2 & a3 --> obj
```

Local development runs the same code as a single box (XAMPP: Apache + PHP + MariaDB, file sessions). Switching to the production topology is configuration only: `SESSION_DRIVER=database|redis`, `DB_READ_HOST=...`.

## 3. Code structure

```
app/
├── Core/                 # framework kernel — no business rules
│   ├── Http/             # Request, Response, Router, Kernel, middleware contract
│   ├── Database/         # Connection (PDO), transactions, Migrator
│   ├── Session/          # Session + file/database handlers
│   ├── Security/         # Csrf, RateLimiter, PasswordHasher
│   ├── Validation/       # Validator + ValidationException
│   ├── View/             # View renderer, escaping
│   ├── I18n/             # Translator (ar / en)
│   ├── Support/          # Money, Clock, Str
│   ├── Exceptions/       # HttpException family + Handler
│   ├── Container.php     # tiny DI container
│   └── Application.php   # bootstraps config, container, routes
├── Http/Middleware/      # Authenticate, Authorize, VerifyCsrf, SecurityHeaders, SetLocale …
└── Modules/              # one folder per bounded context
    ├── Auth/             # login, logout, throttling
    ├── Tenancy/          # restaurants, tenant context, onboarding
    ├── Users/            # staff, roles, permissions
    ├── Catalog/          # categories, menu items
    ├── Tables/           # dining tables
    ├── Orders/           # POS, order lifecycle, pricing, receipts, ZATCA QR
    ├── Kitchen/          # kitchen display feed + status moves
    ├── Reports/          # sales reports, CSV export
    ├── Settings/         # restaurant profile, tax, receipt
    └── Audit/            # audit trail of sensitive actions
```

Each module follows the same shape:

```
Modules/Orders/
├── Http/          OrderController, PosController      ← thin: parse input, call service, return response
├── Services/      OrderService, PriceCalculator        ← business rules, transactions
├── Repositories/  OrderRepository                      ← SQL only, always tenant-scoped
├── Domain/        OrderStatus, OrderType, PaymentMethod, value objects
├── Policies/      OrderPolicy                          ← who may do what
└── routes.php     route table for the module
```

## 4. Layers and dependency rule

```mermaid
flowchart TB
    mw[Middleware<br/>auth · csrf · locale · headers] --> ctl
    ctl[Controller<br/>HTTP in / out] --> svc
    ctl --> pol[Policy]
    svc[Service<br/>business rules · transactions] --> repo
    svc --> dom[Domain<br/>enums · value objects]
    repo[Repository<br/>SQL, tenant-scoped] --> db[(Connection / PDO)]
    ctl --> view[View<br/>escaped templates]
```

Rules (enforced in code review; PHPStan checks types and dead code on every push):

1. Dependencies point down only. A repository never calls a service; a service never touches `$_POST` or renders HTML.
2. Controllers hold no business logic: validate → call one service method → respond.
3. Only repositories write SQL, and every repository method takes the tenant from `TenantContext`, never from user input.
4. Services depend on interfaces (`OrderRepositoryInterface`, `Clock`) so they are unit-testable with fakes (Dependency Inversion).
5. A module may call another module only through its service, never its repository (e.g. `Orders` asks `Catalog\MenuItemService` for prices).

## 5. Module dependency graph

```mermaid
flowchart LR
    Auth --> Users
    Auth --> Tenancy
    Users --> Tenancy
    Catalog --> Tenancy
    Tables --> Tenancy
    Orders --> Catalog
    Orders --> Tables
    Orders --> Settings
    Orders --> Audit
    Kitchen --> Orders
    Reports --> Orders
    Settings --> Tenancy
    Users --> Audit
```

No cycles. `Tenancy` is the root every module depends on.

## 6. Request lifecycle

```mermaid
sequenceDiagram
    autonumber
    participant B as Browser
    participant I as public/index.php
    participant K as Http\Kernel
    participant M as Middleware pipeline
    participant R as Router
    participant C as Controller
    participant S as Service
    participant D as Repository → DB

    B->>I: HTTP request
    I->>K: Application::boot() → handle(Request)
    K->>R: match(method, path)
    R-->>K: Route + params (404 / 405 otherwise)
    K->>M: SecurityHeaders → StartSession → SetLocale → VerifyCsrf → Authenticate → ResolveTenant → Authorize
    M->>C: action(Request, params)
    C->>S: validated input
    S->>D: tenant-scoped queries (inside a transaction when writing)
    D-->>S: rows / ids
    S-->>C: result
    C-->>K: Response (HTML / JSON / redirect)
    K-->>B: send headers + body
```

Any exception thrown on the way is converted by `Exceptions\Handler` into a 403/404/419/422/429/500 response — JSON for `Accept: application/json`, an HTML error page otherwise. Stack traces are shown only when `APP_DEBUG=true`.

## 7. SOLID in this codebase

| Principle | Where it shows |
|---|---|
| Single responsibility | `PriceCalculator` only computes totals; `OrderNumberGenerator` only allocates numbers; `OrderService` orchestrates |
| Open/closed | New middleware or modules plug in through route tables; payment methods are an enum with behaviour |
| Liskov | `SessionHandler` implementations (file / database) are interchangeable behind `\SessionHandlerInterface` |
| Interface segregation | Small interfaces (`Clock`, `OrderRepositoryInterface`) instead of a god model |
| Dependency inversion | Services receive interfaces through the container; tests swap in fakes |
