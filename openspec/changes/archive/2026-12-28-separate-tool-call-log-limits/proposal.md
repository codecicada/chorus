# Proposal

- The tool call log keeps the newest entries per client and per kind of call, not per user.
- Kinds: changes, reads, and calls that reached no tool.
- An hourly job applies these limits. The daily job still deletes entries older than 30 days.

## Why

One limit covers all of a user's entries today. A busy client shortens the history of the others, and many reads shorten the history of changes.

## What Changes

- Limits per client: 10,000 changes, 10,000 reads, 1,000 rejected calls.
- The table gets a column for the kind of call.

## Non-goals

- No change to the 30 days or to the log's API.
- No admin setting.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `tool-call-log`.

## Impact

`lib/Log/`, `lib/BackgroundJob/`, one migration, settings page, README.
