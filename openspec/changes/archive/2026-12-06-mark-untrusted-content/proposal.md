# Proposal

- `ToolDefinition` gains `untrusted`, the result fields that may hold text written by other people; Chorus names them in the description and in a notice after each result.
- `ToolDefinition` gains `openWorld`, published as `openWorldHint`, for tools that reach outside the instance or deliver to other people.
- Provider contract 0.6.0, additive: existing providers keep working unchanged.

## Why

Tools return text from feed authors, Talk guests, board members and event organisers next to tools that send data out. Nothing marks that text, and `openWorldHint` is always false, so a prompt injection can steer a client that auto-approves.

## Non-goals

- Changing result shapes: `structuredContent` stays as specified.
- Hint defaults (a separate change).
- A grant level for sending data out.

## Impact

Bundled tools gain the hints. Clients see a notice block and `openWorldHint` true on outward tools.
