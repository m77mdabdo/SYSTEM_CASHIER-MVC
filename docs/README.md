# Restaurant POS — engineering docs

| Doc | What it answers |
|---|---|
| [01 · Audit of v0](01-audit.md) | What the first version did and why it was rebuilt |
| [02 · Architecture](02-architecture.md) | Context, containers, code structure, layers, request lifecycle |
| [03 · Data model](03-data-model.md) | ERD, indexes, order numbering, order state machine |
| [04 · Core flows](04-flows.md) | Onboarding, login, POS order, kitchen feed, cancel, receipt |
| [05 · Scalability](05-scalability.md) | Load model for 1M users and the decisions it drives |
| [06 · Security](06-security.md) | Threat model, headers, permission matrix, review checklist |
| [07 · Roadmap](07-roadmap.md) | Phased task specs with acceptance criteria and tests |
| [08 · Review](08-review.md) | Security checklist results and EXPLAIN-based performance review |
| [09 · v2 product plan](09-v2-product-plan.md) | Product review findings, design direction, v2 data model, flows and delivery plan |
| [10 · Deploying to Hostinger](10-deploy-hostinger.md) | Release package, hPanel setup, database with or without SSH, updates, recovery |

## Architecture decision records

| ADR | Decision |
|---|---|
| [0001](adr/0001-native-php-mvc.md) | Keep a native PHP MVC kernel instead of a framework |
| [0002](adr/0002-shared-database-multi-tenancy.md) | Shared database, `restaurant_id` on every row |
| [0003](adr/0003-money-as-integer-minor-units.md) | Money as integer halalas |
| [0004](adr/0004-kitchen-polling-with-etag.md) | Kitchen display: versioned polling with ETag/304 before SSE |
