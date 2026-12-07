# Proposal

- `destructive` and `openWorld` default to `!readOnly` when a provider leaves them out, as MCP's own annotation defaults do.
- A write tool without hints needs the `delete` grant and publishes `destructiveHint` and `openWorldHint` true.
- Provider contract 0.7.0, breaking; bundled tools state their hints and keep their levels.

## Why

A third-party write tool that forgets its hints is published as safe and runs at `write`, so clients may skip confirmation for a tool that deletes data or sends it out. Missing hints should fail closed.

## Non-goals

- Changing any bundled tool's level or annotations.
- Changing the `idempotent` default or the grant levels.
- Changing the `readOnly` default.

## Impact

Third-party providers that omit `destructive` or `openWorld` on write tools move to `delete` and gain both hints true; they should set hints explicitly. Bundled providers are unchanged.
