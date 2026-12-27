# Proposal

- Chorus records every tool call: time, client, tool, target and outcome, never content.
- Each user reads their own entries at Settings → Personal → Chorus. MCP clients cannot.
- Contract 0.9.0, additive: `ToolDefinition` gains `loggedArguments`, the arguments the log may keep.

## Why

Chorus keeps no record of tool calls, so a user cannot see what a client read, changed or deleted.

## Non-goals

- A log for admins in Chorus: write and delete calls go to Nextcloud's audit log instead.
- Logging failed sign-ins, malformed requests and tool listings.
- Limits on app passwords.
- Deleting or exporting entries.

## Impact

A table, a daily job, an OCS route, a middleware and a section on the personal page. One more insert per call.
