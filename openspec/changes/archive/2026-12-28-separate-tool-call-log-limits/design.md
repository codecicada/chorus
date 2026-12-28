# Design

## Context

Seam: `ToolCallStore::keepNewest()`, called by a background job.

`ToolCall` already knows whether a provider was called and whether the tool could change something, but the table does not store it. The outcome alone cannot tell: `invalid` covers both a broken schema and a provider's refusal.

## Decision

- `CallKind` (`change`, `read`, `rejected`) holds the limits, and `ToolCall::kind()` gives a call's kind. A change is exactly a call that gets an audit event.
- A migration adds `call_kind`, with the default `change`, and an index on user, client, kind and id.
- A new hourly job `ToolCallLimits` applies the limits. `ToolCallCleanup` keeps the age limit.

## Consequences

- A user's log can hold up to 21,000 entries per client. A user has to approve or create each client, so the number stays small.
- Within one kind, a client's newer calls still replace its older ones. They are in the log themselves.
- Entries from before the update count as changes until they are 30 days old.
- Going back to an older version keeps the column. Its default lets the older version write entries.

## Alternatives

- Keep every change for 30 days: a client that writes without pause would fill the database.
- One entry with a count for repeated calls: calls that differ in one argument would not merge.
- Make the existing job hourly: Nextcloud keeps a job that once ran as not time-sensitive inside the maintenance window, also after an update changes that.
- Apply the limits on each write: every call would pay for it.
