# ADR-0002 · Shared database, `restaurant_id` on every row

**Status:** accepted

## Options
1. Database per tenant — strongest isolation, but 50,000 databases to migrate and monitor.
2. Schema per tenant — same operational cost on MySQL.
3. **Shared tables with a tenant column** — one schema, one migration run.

## Decision
Option 3. The tenant comes only from the authenticated user (`TenantContext`), every repository method filters by it, and every index starts with `restaurant_id`.

## Consequences
- ➕ Cheap to operate; onboarding a restaurant is two inserts.
- ➕ Tenants can later be moved to other shards by id without schema changes.
- ➖ Isolation depends on code discipline → enforced by repository design, the review checklist and `TenantIsolationTest`.
