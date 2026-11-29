# Proposal

- Add `ToolResult::list(array $items)`, which always gives `{"items": [...]}`.
- An empty list gives `{"items": []}`, so clients can always read `items`.
- Additive: `data()` is unchanged; the contract goes from 0.1.0 to 0.2.0.

## Why

`data()` wraps a non-empty list as `{"items": [...]}` but encodes an empty list as `{}`, because
an empty PHP list is an empty array. A client that reads `items` breaks on the empty case.

## What Changes

- `ToolResult::list()` in `lib/Provider/ToolResult.php`, with tests.
- `Contract::VERSION` becomes `0.2.0`; CHANGELOG and provider guide updated.

## Non-goals

- No change to `data()`: `data([])` still gives `{}`.
- No caller-chosen key: the key is always `items`.
- No provider changes; `files_list` builds its own object.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `provider-contract`: `ToolResult` gains `list()`; contract version `0.2.0`.

## Impact

`lib/Provider/`, its tests, CHANGELOG and the provider guide.
