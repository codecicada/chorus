# Design

## Context

MCP requires `structuredContent` to be an object. `ToolResult::data()` wraps a non-empty list as
`{"items": [...]}`. An empty list is `[]` in PHP, the same value as an empty array, so `data([])`
cannot tell "empty list" from "empty object" and encodes `{}`. That behaviour is specified
("Empty data") and tested. A provider that returns a list gives clients `{"items": [...]}` most
of the time and `{}` when the list is empty.

## Decision

1. **Add `ToolResult::list(array $items)`.** The caller states the intent, so emptiness no longer
   decides the shape. It always gives `structuredContent` `{"items": [...]}` and the same JSON as
   text; `list([])` gives `{"items": []}`. Keys of `$items` are dropped, so `items` always
   encodes as a JSON array.
2. **Keep `data()` as it is.** `data([])` still gives `{}`; `data([1, 2])` still wraps.
3. **The key is always `items`.** It matches what `data()` already produces for lists.
4. **Minor bump to `0.2.0`.** The change adds a method and breaks no provider.

## Consequences

- Providers that return lists should call `list()`; clients can rely on `items` being present.
- Existing providers keep working without changes.
- Two ways to return a non-empty list remain (`data()` and `list()`); the guide recommends
  `list()`.

## Alternatives

- **Change `data([])` to give `{"items": []}`.** Rejected: breaking, and `{}` is a valid empty
  object result too; `data()` cannot know which one the provider meant.
- **Let the caller name the key, `list($items, 'cards')`.** Rejected: one fixed key keeps clients
  simple, and a provider that wants another shape can build an object with `data()`.
