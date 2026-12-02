# Proposal

- Chorus keeps its own MCP handler and does not move to `mcp/sdk` now: the SDK is experimental
  before 1.0, and adds eleven libraries that Nextcloud does not ship.
- Providers publish tools only. The contract offers no MCP resources or prompts, and the
  specs now say so.
- The decision is revisited when `mcp/sdk` reaches 1.0, or when Chorus needs something the
  handler lacks.

## Why

`McpServer.php` and an archived design left this open. Until it is settled, resources and
prompts cannot be planned.

## What Changes

- A requirement in `provider-contract`, a scenario in `mcp-endpoint`, the comment in
  `McpServer.php`.

## Non-goals

- No behaviour change, no new dependency, no support for protocol `2026-07-28`.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `provider-contract`: providers publish tools only.
- `mcp-endpoint`: `initialize` with `2026-07-28` gets `2025-11-25`.

## Impact

`lib/Mcp/McpServer.php` (comment), one unit test, smoke, docs.
