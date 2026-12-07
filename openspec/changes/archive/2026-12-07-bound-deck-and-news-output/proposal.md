# Proposal

- `deck_list_cards` returns at most 500 cards and cuts each description to 10,000 characters; a new optional `stackId` lists one stack.
- `news_read_item` cuts `body` to 200,000 characters.
- Both results gain `truncated`, true when a cap cut something.

## Why

Both tools return whatever the board or feed item holds, and other people control that size. A board with thousands of cards or an item with a huge body gives a result that can exhaust the client's context or the server's memory.

## Non-goals

- Paging inside one stack (an offset or cursor).
- Bounding other Deck and News tools, which return one card or a bounded list.
- Loading less from Deck: it still reads the whole board.

## Impact

`deck_list_cards` gains `stackId` and `truncated`; `items` keeps its shape. `news_read_item` gains `truncated`. Small boards and items look as before.
