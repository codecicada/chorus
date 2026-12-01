# Proposal

- Chorus validates call arguments against a subset of JSON Schema before any provider runs.
- The first violation is a tool error in the style `path must be a string`.
- A malformed input schema drops its tool with a warning; unknown keywords are not enforced.

## Why

Chorus only checks that `required` keys exist, so `null` passes and each provider repeats type
checks (README roadmap item 5).

## What Changes

- `lib/Tools/SchemaValidator.php`, used by `ToolRegistry` to check schemas and arguments.
- Contract 0.4.0, CHANGELOG, provider guide lists the subset.

## Non-goals

- No library; no `oneOf`, `pattern`, `format`, `$ref`.
- `additionalProperties` refused only when a schema sets it.
- Files keeps its own checks.

## Capabilities

### Modified Capabilities

- `provider-contract`: argument validation replaces the required-argument check; invalid schemas; version.

## Impact

`lib/Tools/`, tests, `docs/writing-a-provider.md`, `CHANGELOG.md`, `README.md`.
