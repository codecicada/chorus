# Design

## Context

Seam: `ToolRegistry::run()`, right before it calls the provider.

`ToolRegistry` records a call in a `finally` block. PHP runs that block only when the call returns or throws, so a call that does not end leaves no entry.

## Decision

- `ToolCallLog::start()` stores the entry with outcome `started` and gives its id to the `ToolCall`. `record()` then updates that entry with the outcome and the target.
- Without an id, `record()` adds the entry as before. That is the case for a rejected call, for a call that begins inside an open database transaction, and when `start()` could not write.

## Consequences

- Each call that reaches a provider costs one more query.
- Entries are in the order in which the calls began.
- A call that is running and one that never ended look the same.
- An older version of Chorus shows `started` as it is.
- A call that does not end has an entry but no audit event.

## Alternatives

- A PHP shutdown function that writes the entry: it does not run when the process is killed.
- Log both the start and the end as entries: one call would take two places in the limits.
- Send the audit event before the call: it could not name the outcome.
