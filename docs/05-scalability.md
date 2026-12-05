# 05 · Scalability — designing for 1,000,000 users

## Load model (assumptions, stated so they can be challenged)

| Assumption | Value |
|---|---|
| Registered users (staff accounts) | 1,000,000 |
| Restaurants (tenants) | 50,000 (≈ 20 staff each) |
| Orders per restaurant per day | 300 average |
| Items per order | 3 average |
| Peak factor (lunch / dinner) | 3× average |
| Kitchen screens online at peak | 1 per restaurant → 50,000 |

## Derived load

| Metric | Average | Peak |
|---|---|---|
| Orders / day | 15,000,000 | — |
| Order writes / s | ≈ 175 | ≈ 520 |
| Row inserts / s (order + 3 items + counter) | ≈ 875 | ≈ 2,600 |
| Kitchen polls / s (every 4 s) | — | ≈ 12,500 |
| Order data / day (≈ 1 KB per order incl. items + indexes) | ≈ 15 GB | — |

Reading: the **write path is modest** for a single well-tuned primary; the **kitchen polling is the hottest path** and the **data volume** is what grows without bound. The design targets those two.

## Decisions

### 1. Stateless application tier
- No local state in PHP processes. Sessions move from files to the `database` driver (built in) or Redis (`SESSION_DRIVER`), so any app node can serve any request.
- Scale horizontally behind a load balancer; PHP-FPM with OPcache, `opcache.validate_timestamps=0` in production.
- One page render is a handful of indexed queries; budget ≤ 50 ms server time for POS requests.

### 2. Kitchen feed: 304 instead of queries
- Each restaurant row carries `kitchen_version`, bumped in the same transaction as any order change.
- `GET /kitchen/feed` compares it with `If-None-Match` and answers **304 with no body** when nothing changed — a single primary-key read.
- With Redis, the version is cached (`kv:{restaurant}`), turning most polls into zero database work.
- Next step: Server-Sent Events from a small async gateway subscribed to Redis pub/sub; the version contract stays the same.

### 3. Database
- **Every query starts with `restaurant_id`**, matching the leading column of its index (see [03-data-model.md](03-data-model.md)). No full scans, no cross-tenant queries on the hot path.
- **Read/write split:** reports and exports use `DB_READ_HOST` (replica). The POS and kitchen always read the primary to avoid replication lag on fresh orders.
- **Partitioning:** `orders` and `order_items` partitioned by month on `placed_at` once a table passes ~100 M rows; old partitions are archived to object storage as compressed CSV/Parquet and dropped.
- **Sharding path:** because `restaurant_id` is in every table and every key, tenants can be moved to separate database clusters by a `restaurant_id → shard` map without schema changes. Global tables (`users` email index) stay on a small directory database.
- Connection pooling via ProxySQL / MaxScale in front of the primary.

### 4. Atomic counters and idempotency
- Daily order numbers come from one `INSERT … ON DUPLICATE KEY UPDATE` per order — no retry loops, contention only within one restaurant.
- Terminals send an `idempotency_key` (UUID). Retries after a timeout return the same order instead of charging twice.

### 5. Caching
- Per-request memoisation of the restaurant settings and the user.
- Menu (categories + items) cached per restaurant with a version key, invalidated on catalog writes (Redis in production, no cache locally).
- Static assets fingerprinted (`app.css?v=<hash>`), served by the CDN with `Cache-Control: immutable`.

### 6. Rate limiting and abuse
- Login: 5 attempts / 15 min per email+IP. Onboarding: 3 sign-ups / hour per IP.
- Storage backend is pluggable (`rate_limits` table locally, Redis in production).

### 7. Observability
- Structured JSON logs (request id, restaurant id, user id, duration) to stdout → log pipeline.
- Health endpoint `GET /health` (DB ping) for the load balancer.
- Metrics to watch: p95 POS latency, orders/s, 5xx rate, replica lag, kitchen 304 ratio.

### 8. Background work
- Heavy reports, CSV exports and archiving run in a worker reading the replica, never inside a web request.

## Deployment view

```mermaid
flowchart LR
    subgraph Edge
        cdn[CDN]
        waf[WAF + LB]
    end
    subgraph Compute["Autoscaling group"]
        n1[nginx + php-fpm]
        n2[nginx + php-fpm]
        n3[nginx + php-fpm]
    end
    subgraph Data
        redis[(Redis cluster)]
        proxy[ProxySQL]
        p[(Primary)]
        r1[(Replica 1)]
        r2[(Replica 2)]
    end
    s3[(Object storage)]
    w[Workers]

    cdn --> waf --> n1 & n2 & n3
    n1 & n2 & n3 --> redis
    n1 & n2 & n3 --> proxy --> p
    proxy --> r1 & r2
    p --> r1 & r2
    w --> r2
    w --> s3
```

## What is implemented now vs. later

| Capability | Status |
|---|---|
| Tenant-scoped schema and indexes | ✅ implemented |
| Atomic order numbering, idempotency key | ✅ implemented |
| Kitchen feed with `kitchen_version` + ETag/304 | ✅ implemented |
| Database session driver (stateless app nodes) | ✅ implemented |
| Login / sign-up rate limiting | ✅ implemented |
| Health endpoint | ✅ implemented |
| Read replica connection for reports | ✅ configurable (`DB_READ_HOST`) |
| Redis drivers, SSE gateway, partitioning, sharding, workers | 📋 roadmap phase 6 |
