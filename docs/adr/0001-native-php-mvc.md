# ADR-0001 · Keep a native PHP MVC kernel

**Status:** accepted · **Context:** v0 used a hand-written MVC with real defects (open routing, no middleware, connection per model).

## Decision
Keep the native-PHP approach and rebuild the kernel properly: explicit router, middleware pipeline, DI container, a single PDO connection, a validator and an escaped view layer. Only small, focused Composer packages are used (`vlucas/phpdotenv`, `chillerlan/php-qrcode`; PHPUnit and PHPStan for development).

## Consequences
- ➕ Every layer is visible and owned; runs on any shared host or XAMPP without extra services.
- ➕ Small footprint and fast cold starts.
- ➖ Features a framework gives for free (queues, mail) must be built when needed — tracked in the roadmap.
