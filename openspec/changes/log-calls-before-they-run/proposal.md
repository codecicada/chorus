# Proposal

- Chorus logs a tool call before the tool runs, with the new outcome `started`.
- When the call ends, that entry gets its final outcome.
- The personal settings show `started` as "Not finished".

## Why

An entry is written only after the tool has run. A call that is still running, or that never ends, is not in the log, even if it has already changed something.

## What Changes

- A new outcome, `started`, also in the log's API.
- An entry's time is when the tool was called, not when it ended.

## Non-goals

- No audit event for a call that does not end.
- No change to how rejected calls are logged: no tool runs for them.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `tool-call-log`.

## Impact

`lib/Log/`, `lib/Tools/ToolRegistry.php`, the personal settings page, README. No migration.
