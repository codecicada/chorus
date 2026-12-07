# Design

## Context

`ToolDefinition` defaults every hint to false. `Level::forTool` gives a tool that is neither read-only nor destructive the `write` level, and `ToolRegistry::listTools` publishes `destructiveHint` and `openWorldHint` false for it. A provider that forgets the hints on a tool that deletes data or reaches other people gets the weakest gate and tells clients it is safe. MCP defaults `destructiveHint` and `openWorldHint` to true when absent.

## Decision

- The seam is the `ToolDefinition` constructor. `destructive` and `openWorld` become `?bool = null`; the constructor resolves null to `!readOnly`. The public properties stay `bool`, so `Level::forTool`, `ToolRegistry` and the providers read them unchanged.
- A read-only tool without these hints stays non-destructive and closed-world; a write tool without them is destructive and open-world, so it needs `delete` (scenario "Tool without hints") and publishes both hints true.
- Every bundled write tool states `destructive: false` and `openWorld: false` where it means them. A unit test pins the four hints of every bundled tool to their values before the change.
- Contract 0.7.0. Breaking, so the CHANGELOG tells provider authors to set hints explicitly.

## Consequences

- A third-party write tool without hints moves from `write` to `delete`; users with a `write` grant stop seeing it until the provider sets hints or an admin raises the grant.
- Clients confirm such tools, as they would for a tool that publishes no annotations.
- Bundled provider code grows by one or two named arguments per write tool.

## Alternatives

- Keep false defaults and warn in the log: the gate stays open.
- Require every hint and drop a tool without them: breaks every existing provider at once.
- Default `destructive` to true but `openWorld` to false: still under-reports tools that send data out.
