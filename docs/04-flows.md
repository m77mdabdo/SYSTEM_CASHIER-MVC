# 04 · Core flows

## 1. Restaurant onboarding

A new restaurant signs up and becomes a tenant with its owner account in one transaction.

```mermaid
sequenceDiagram
    autonumber
    actor O as Owner
    participant C as Tenancy\OnboardingController
    participant S as OnboardingService
    participant DB as DB (transaction)
    O->>C: POST /register (restaurant, name, email, password)
    C->>C: CSRF ✓, rate limit ✓, validate
    C->>S: register(input)
    S->>DB: BEGIN
    S->>DB: INSERT restaurants (slug made unique)
    S->>DB: INSERT users (role = owner, argon2id hash)
    S->>DB: INSERT default categories + tables
    S->>DB: COMMIT
    S-->>C: owner
    C->>C: session regenerate, log in
    C-->>O: 302 /dashboard
```

## 2. Login with throttling

```mermaid
sequenceDiagram
    autonumber
    actor U as Staff
    participant C as Auth\LoginController
    participant L as RateLimiter
    participant A as AuthService
    U->>C: POST /login (email, password)
    C->>L: tooManyAttempts(email|ip, 5 / 15 min)?
    alt locked
        C-->>U: 429 "try again in N minutes"
    else allowed
        C->>A: attempt(email, password)
        A->>A: password_verify (constant-time; dummy hash when user unknown)
        alt valid and active
            A->>A: rehash if algorithm changed, last_login_at = now
            C->>L: clear(key)
            C->>C: session_regenerate_id, store user id
            C-->>U: 302 to role home (POS / Kitchen / Dashboard)
        else invalid
            C->>L: hit(key)
            C-->>U: back with generic "invalid credentials"
        end
    end
```

The error message never says whether the email exists.

## 3. Placing an order at the POS (the critical path)

```mermaid
sequenceDiagram
    autonumber
    actor K as Cashier
    participant UI as pos.js
    participant C as Orders\PosController
    participant S as OrderService
    participant P as PriceCalculator
    participant N as OrderNumberGenerator
    participant R as OrderRepository
    participant DB as DB

    K->>UI: add items, choose type/table, enter cash
    UI->>C: POST /pos/orders (JSON: items[id, qty, note], type, table, payment, paid, idempotency_key) + X-CSRF-Token
    C->>C: validate shape (422 on error)
    C->>S: place(command)
    S->>R: findByIdempotencyKey(key)
    alt already placed (retry / double click)
        S-->>C: existing order (200, same receipt)
    else new
        S->>DB: BEGIN
        S->>DB: SELECT menu items WHERE restaurant_id = ? AND id IN (...) AND is_available
        Note over S: prices come from the DB, never from the client
        S->>P: calculate(lines, tax rate, inclusive?)
        P-->>S: subtotal, tax, total (integer halalas)
        S->>S: cash ≥ total? change = paid − total
        S->>N: next(restaurant, business_date)
        S->>R: insert order + items (one multi-row INSERT)
        S->>DB: UPDATE restaurants SET kitchen_version = kitchen_version + 1
        S->>DB: COMMIT
        S-->>C: order
    end
    C-->>UI: 201 {id, number, total, change, receipt_url}
    UI->>K: show change due, open receipt for printing
```

Failure modes handled: unknown or unavailable item → 422; tendered cash below total → 422; table from another restaurant → 422; duplicate submit → same order returned; DB error → full rollback, nothing half-written.

## 4. Kitchen display with conditional polling

```mermaid
sequenceDiagram
    autonumber
    participant KDS as kitchen.js (every 4 s)
    participant C as Kitchen\KitchenController
    participant DB as DB
    KDS->>C: GET /kitchen/feed  If-None-Match: "v812"
    C->>DB: SELECT kitchen_version FROM restaurants WHERE id = ? (PK lookup)
    alt version unchanged
        C-->>KDS: 304 Not Modified (no body)
    else changed
        C->>DB: active orders (status IN pending, preparing, ready) — index (restaurant_id, status, placed_at)
        C->>DB: their items in ONE query (order_id IN …)
        C-->>KDS: 200 JSON + ETag "v815"
    end
    KDS->>C: POST /kitchen/orders/{id}/advance (CSRF)
    C->>C: policy: kitchen.update
    C->>DB: transition via OrderStatus, bump kitchen_version
    C-->>KDS: 200 new status
```

Most polls are a primary-key read returning 304, which keeps a busy kitchen screen cheap. Server-Sent Events are the next step (see roadmap) without changing the version mechanism.

## 5. Cancelling or refunding an order

An unpaid order is simply cancelled. A paid one (pending, preparing, ready or
completed) is refunded in full: a `refunds` row records the cash and card
parts and the shift that paid the cash out, which is the open shift on the
refunding device's register (the order's own shift if that is still open and
the device has no register). The drawer must hold the cash. Ingredients go
back to stock only if the kitchen had not started (status `pending`).

```mermaid
sequenceDiagram
    autonumber
    actor M as Manager
    participant C as Orders\OrderController
    participant Pol as OrderPolicy
    participant S as OrderService
    participant A as AuditLogger
    M->>C: POST /orders/{id}/cancel (reason)
    C->>Pol: can(user, orders.cancel)?
    alt no
        C-->>M: 403
    else yes
        C->>S: cancel(id, reason, user)
        S->>S: load order (tenant-scoped, FOR UPDATE)
        S->>S: OrderStatus::canTransitionTo(cancelled)?
        opt order is paid
            S->>S: drawer of the refunding shift covers the cash part?
            S->>S: insert refund (cash, card, shift)
            S->>S: return stock if still pending
        end
        S->>A: log("order.cancelled" or "order.refunded", order, {reason, total})
        S-->>C: ok
        C-->>M: 302 back with flash
    end
```

## 6. Receipt

`GET /orders/{id}/receipt` renders an 80 mm (or 58 mm, per settings) print layout: restaurant name, VAT number, order number, date/time in the restaurant's zone, line items, subtotal, VAT, total, paid, change, and a ZATCA phase-1 QR code (TLV: seller name, VAT number, timestamp, total, VAT — base64). The page calls `window.print()` from its own script file. With "print after every payment" on, the POS loads it in a hidden same-origin frame (the receipt is the only page allowed to be framed, by this site only); Chrome started with `--kiosk-printing` then prints it without a dialog.

### Receipt printer (ESC/POS)

On a computer with Chrome or Edge, the POS connects to a USB or serial receipt
printer through Web Serial (POS menu → Receipt printer; the browser remembers
it). A receipt is fetched from `GET /orders/{id}/receipt.json` (the same
content and QR as the printed page), drawn on a canvas 576 dots wide (384 for
58 mm) and sent as an ESC/POS raster image (`GS v 0`), so Arabic prints
shaped on any printer, followed by a feed and a partial cut (`GS V 66 3`).
After a cash payment the drawer pin is pulsed (`ESC p 0 25 250`). Opening the
drawer without a sale calls `POST /pos/drawer`, which writes `drawer.opened`
to the audit log. With no printer connected, receipts use the browser's print
window. The encoder is covered by `tests/js/escpos.test.mjs` (`node --test`).

### Offline counter sales

If `POST /pos/orders` gets no response (no network), a paid counter sale is
stored in the browser (`localStorage`, per restaurant and user) with its
idempotency key and **the time it was rung up** (`sold_at`). The cashier gets
the change to give and can print a provisional simplified tax invoice from the
POS page itself, with the ZATCA QR computed in the browser exactly as the
server does (seller, VAT number, time, total, VAT); its reference is the start
of the idempotency key, and the order number is given on sync.

The POS retries every 20 seconds and on the `online` event, oldest first. The
server accepts `sold_at` within the last 48 hours (5 minutes of clock skew) and
uses it for `placed_at`, `paid_at`, the business date and the invoice QR. A
retry of a sale the server already received returns the existing order (200),
so nothing is recorded twice. A refusal (an item removed, the shift closed, a
wrong approval PIN) is kept for a manager to resend or discard.

A discount travels with the sale in the same request and is checked on the
server like a ticket discount (permission, or a manager's PIN approval).
Offline, a cashier with the discount permission can discount; an approval
needs the connection to list approvers. Open tables and their payments still
need the connection: several devices edit the same ticket, and only the server
can order their changes.

## 7. Paired devices, PIN sign-in and shifts

```mermaid
sequenceDiagram
    participant M as Manager
    participant D as Counter device
    participant S as Server
    M->>S: POST /devices/pair (name, register)
    S-->>D: Set-Cookie pos_device = id.token (sha256(token) stored)
    D->>S: GET /lock (cookie) → staff with a PIN
    D->>S: POST /lock (user, PIN) — throttled per user and per device
    D->>S: POST /shift/open (opening float)
    Note over S: open_register_id is UNIQUE: one open shift per register
    D->>S: POST /pos/orders → order.shift_id = open shift (422 if none)
    D->>S: POST /shift/cash (paid in / out, reason)
    D->>S: POST /shift/close (counted cash, blind)
    S->>S: expected = float + cash sales + paid in − paid out
    S-->>M: Z report: expected, counted, over/short (audited)
```

- The trading day ends at `restaurants.day_cutoff_hour` (default 04:00), so a
  shift that runs past midnight stays on one business date.
- Devices without a register (one browser at a small counter) keep selling
  without shifts; once a device is linked to a register, sales need an open shift.
- Cancelled orders are refunded, so they count as neither cash nor card sales.
- A retried order request returns the original order even if the shift has
  closed since, so a network retry never fails or charges twice.

## 8. Open tickets (table service)

1. `POST /pos/orders` without `payments` opens an unpaid ticket and sends round 1 to the kitchen.
2. `POST /pos/tickets/{id}/items {version, items}` adds a round; if the kitchen had finished, the ticket goes back to *pending*.
3. `POST /pos/tickets/{id}/lines/{lineId}/void` and `/discount` need `orders.cancel` / `orders.discount`,
   or a colleague who has it typing their PIN (`approval: {user_id, pin}`, throttled, audited with both names).
4. `POST /pos/tickets/{id}/pay {version, payments: [{method, amount}]}` settles: card pays an exact amount,
   cash covers the rest with change. `cash_minor` / `card_minor` record what each tender paid, which is what
   shifts and reports add up.

Every change sends the `version` the device saw; a stale version gets **409** and the POS reloads the ticket,
so two tablets serving the same table never overwrite each other. A discount (percent or amount) comes off the
items total before VAT is computed once on the rest. Only a paid ticket is a tax invoice: a bill printed before
payment has no ZATCA QR.
