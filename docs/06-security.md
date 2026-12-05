# 06 · Security

## Threat model

| Asset | Threat | Control |
|---|---|---|
| Other restaurants' data | Tenant A reads or edits tenant B rows by guessing ids | Tenant id comes only from the authenticated session (`TenantContext`); every repository query adds `restaurant_id = ?`; cross-tenant ids return 404. Covered by integration tests |
| Sales totals | Cashier changes prices in the browser | Server reloads prices from `menu_items`; the client sends ids and quantities only |
| Staff accounts | Password guessing | Argon2id (bcrypt fallback), 5 attempts / 15 min per email+IP, generic error message, timing-safe check with dummy hash |
| Sessions | Fixation / theft | `session_regenerate_id(true)` on login and logout; cookie `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS; idle timeout |
| State-changing requests | CSRF | Per-session token, checked on every non-GET request (form field or `X-CSRF-Token` header), `hash_equals` |
| Pages | XSS | All output through `e()` (`htmlspecialchars`, ENT_QUOTES, UTF-8); strict Content-Security-Policy with no inline scripts; JSON for JS passed in `<script type="application/json">` |
| Database | SQL injection | PDO prepared statements only, emulation off; identifiers never come from input; `IN (...)` lists built from placeholders |
| Privileges | Cashier performs manager actions | Role → permission map, `Authorize` middleware per route + policy checks in controllers; tested per role |
| Orders | Silent voids | Cancel requires `orders.cancel` and a reason; written to `audit_logs` with user, ip and amount |
| Config | Leaked secrets | `.env` git-ignored, `.env.example` has no secrets, `APP_DEBUG=false` in production hides stack traces |
| Framing | Clickjacking | `frame-ancestors 'none'`, `X-Frame-Options: DENY` |

## Security headers (every response)

```
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
Strict-Transport-Security: max-age=31536000; includeSubDomains   (HTTPS only)
```

## Roles and permissions

| Permission | Owner | Manager | Cashier | Kitchen |
|---|:-:|:-:|:-:|:-:|
| `dashboard.view` | ✅ | ✅ | | |
| `pos.use` | ✅ | ✅ | ✅ | |
| `orders.view` | ✅ | ✅ | ✅ | |
| `orders.cancel` | ✅ | ✅ | | |
| `kitchen.view` | ✅ | ✅ | ✅ | ✅ |
| `kitchen.update` | ✅ | ✅ | | ✅ |
| `catalog.manage` | ✅ | ✅ | | |
| `tables.manage` | ✅ | ✅ | | |
| `users.manage` | ✅ | ✅ ¹ | | |
| `reports.view` | ✅ | ✅ | | |
| `settings.manage` | ✅ | | | |
| `audit.view` | ✅ | | | |

¹ A manager cannot create, edit or deactivate owners, and nobody can deactivate themselves or the last active owner.

## Review checklist (run before every merge)

- [ ] Every new route has `auth` + a permission middleware (or is deliberately public).
- [ ] Every new repository method filters by `restaurant_id`.
- [ ] No string-built SQL from input; `IN` lists use placeholders.
- [ ] Every template value goes through `e()`.
- [ ] New forms include `csrf_field()`; JS requests send `X-CSRF-Token`.
- [ ] Mass assignment: services pick allowed keys from validated input, never pass `$_POST` through.
- [ ] Uploads (when added): MIME sniffing, size cap, random file name, stored outside the web root.
- [ ] No secrets, keys or `.env` in the diff.
- [ ] A test proves the forbidden case (other tenant, lower role, missing token).
