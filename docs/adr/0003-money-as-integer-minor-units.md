# ADR-0003 · Money as integer minor units

**Status:** accepted · **Context:** v0 stored `FLOAT(12,2)`; `0.1 + 0.2` problems appear in daily totals.

## Decision
Store and compute all amounts as integers in halalas (`*_minor INT UNSIGNED`). Convert only at the edges: parsing user input (`Money::fromDecimal("11.50")` → 1150) and formatting for display. VAT is computed once per order with half-up rounding and frozen on the order together with the rate used.

## Consequences
- ➕ Exact sums in reports; receipt totals always reconcile.
- ➖ Every display goes through `Money::format()` — enforced in views.
