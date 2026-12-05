# ADR-0004 · Kitchen display: versioned polling before SSE

**Status:** accepted

## Context
Up to 50,000 kitchen screens at peak. WebSockets need a long-running server that XAMPP and shared hosts do not provide.

## Decision
Poll every 4 s with `If-None-Match`. Each restaurant has a `kitchen_version` bumped in the same transaction as any order change; unchanged → `304` after one primary-key read.

## Consequences
- ➕ Works everywhere today; cost per idle poll is one indexed read (zero with Redis).
- ➕ The same version is the contract for a later SSE gateway (roadmap N-06).
- ➖ Up to 4 s latency for a new ticket — acceptable for a kitchen.
