# Design

## Context

`DeckToolProvider::listCards()` returns every stack of a board with every non-archived card through `ToolResult::list()`, so the result is `{"items": [stacks]}` with no bound on card count or description length. `NewsToolProvider::fields()` adds the whole plain-text body for `news_read_item`. Board members and feed authors decide both sizes. Other apps read these result shapes, and both tools name their untrusted fields (`items[].cards[].description`, `body`).

## Decision

- `deck_list_cards`:
  - takes an optional `stackId` (integer, minimum 1). A stack that is not among the board's stacks gives `Not found: stack <id>`, the provider's existing not-found form.
  - fills stacks in stack order, and cards in Deck's card order, up to 500 cards. A stack reached after the cap is still listed, with `cards: []`, so the client sees every stack id it can pass as `stackId`.
  - cuts each description to 10,000 characters with `mb_substr`.
  - returns `ToolResult::data(['items' => [...], 'truncated' => bool])`. `truncated` is true when either cap cut something. `items` keeps its shape, so existing readers and the untrusted paths stay valid; `truncated` is a boolean and is not untrusted.
  - The description tells the model to pass `stackId` to page through a large board.
- `news_read_item` cuts `body` to 200,000 characters with `mb_substr` and adds `truncated`. Only `read_item` gets the field; `list_items` items have no body.
- The caps are private constants in each provider, next to `EXCERPT_LENGTH`. No contract change.

## Consequences

- A stack with more than 500 cards can only be read in part; the result says so with `truncated`.
- An empty `cards` list is ambiguous only when `truncated` is true; the description and spec say to page by stack then.
- Deck still loads the whole board into memory; the cap bounds what goes to the client.

## Alternatives

- Drop stacks past the cap: smaller, but the client loses the stack ids it needs to page.
- An offset or cursor argument: exact paging, but more state for a case `stackId` mostly covers.
- A `truncated` field on each card or stack: more precise, but more fields to spec for little gain.
- Keep `ToolResult::list()` and put `truncated` in the text: clients reading `structuredContent` would not see it.
