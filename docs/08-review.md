# 08 · Security and performance review (T-23)

Review of v1 against the checklist in [06-security.md](06-security.md) and the load model in [05-scalability.md](05-scalability.md). Every row points to the code or the test that proves it.

## Security

| Check | Result | Evidence |
|---|---|---|
| Every route has `auth` + a permission (or is deliberately public) | ✅ | Public: `/`, `/login`, `/register`, `/health`, `/locale`. All module `routes.php` files wrap routes in `auth` + `can:*`. `RolePermissionTest` locks the matrix |
| Tenant isolation | ✅ | Every repository method filters by `TenantContext::id()`. Another restaurant's ids return 404 — covered for staff, categories, items, tables, orders, receipts, kitchen, reports |
| SQL injection | ✅ | PDO with emulated prepares off; no SQL is built from input; `IN (...)` lists use `Connection::placeholders()`; LIKE wildcards escaped (`MenuItemTest::test_search_treats_wildcards_literally…`) |
| Prices from the client | ✅ | Client sends ids + quantities only; extra fields are dropped by the validator and prices are read with `FOR UPDATE` (`PlaceOrderTest::test_cash_order_is_priced_from_the_database…`) |
| XSS | ✅ | All template output through `e()`; strict CSP (`script-src 'self'`, no inline scripts or styles); JS data in `<script type="application/json">` with `JSON_HEX_*` flags; dynamic DOM built with `textContent` |
| CSRF | ✅ | `VerifyCsrfToken` on every non-GET request, `hash_equals`; forms + `X-CSRF-Token` header (`KernelTest`) |
| Session security | ✅ | `session.use_strict_mode`, HttpOnly, SameSite=Lax, Secure on HTTPS, regeneration on login/logout, idle timeout |
| Brute force | ✅ | 5 attempts / 15 min per email+IP, 3 sign-ups / hour / IP, keys hashed (`LoginTest`, `OnboardingTest`) |
| User enumeration | ✅ | Same message for unknown email and wrong password; dummy hash keeps timing equal |
| Mass assignment | ✅ | Validator returns only declared keys; repositories whitelist columns (`RestaurantRepository::UPDATABLE`) |
| Privilege escalation | ✅ | Managers cannot create/edit owners; nobody can demote or deactivate themselves; last owner protected (`StaffManagementTest`) |
| Open redirects | ✅ | Redirects only to the app's own origin (`KernelTest::test_foreign_referer_is_never_used_for_redirects`) |
| CSV formula injection | ✅ | Cells starting with `= + - @` (non-numeric) are prefixed (`DateRangeTest`) |
| Audit trail | ✅ | Cancellations, role changes, (de)activations, price and settings changes |
| Secrets | ✅ | `.env` ignored; `.env.example` has no secrets; `APP_DEBUG=false` hides traces; no keys in the repo |
| Uploads | n/a | No file uploads in v1 (menu images are roadmap) |

## Performance

`EXPLAIN` on the seeded demo (741 orders) — every hot query uses an index that starts with `restaurant_id`:

| Query | Index | Notes |
|---|---|---|
| Kitchen feed (active orders) | `orders_restaurant_status_placed_index` (range) | Small bounded filesort over open orders only; most polls stop earlier at the 304 check (one PK read) |
| Items for a page of orders | `order_items_order_index` | One `IN (...)` query per page — no N+1 |
| Orders list for a day | `orders_restaurant_date_number_unique` (ref) | Sorted by the daily number → **no filesort** (changed in this review) |
| Report aggregates | `orders_restaurant_date_number_unique` (range on business_date) | Runs on `DB_READ_HOST` when configured; range capped at 366 days |
| POS menu | `categories_restaurant_active_sort_index` + `menu_items_category_fk` | One query for the whole menu |
| Order number | `order_counters` PK | One atomic upsert, no retry loop |

Other checks:

- **Transactions are short:** pricing, numbering and inserts only; no network calls inside.
- **CSV export** streams rows in keyset chunks (`id > ?`) — memory stays flat for large ranges.
- **Static assets** carry a content hash in the URL and `Cache-Control: immutable` (public/.htaccess).
- **Fonts** are self-hosted woff2 subsets split by `unicode-range`; Arabic pages do not download Latin weights they do not use.
- **No JavaScript framework:** POS ≈ 16 KB, kitchen ≈ 7 KB, shared ≈ 8 KB (unminified); charts are server-rendered SVG.
