# Proposal

- Whiteboard element `id`, `from` and `to` accept at most 255 characters.
- A longer value is a tool error from the schema check, before the board is read.
- No other input or output changes.

## Why

These three strings had no bound, unlike element `text`. One call could write an id of several MiB into the board file, and Chorus would hold it in memory first.

## Non-goals

- Ids already on a board: they are read as they are.
- Other Whiteboard limits (`maxItems` 200, `text` 4096): unchanged.

## Impact

A client that sends an id longer than 255 characters gets an error instead of a write. The ids Chorus and Whiteboard generate have 20 or 21 characters. No contract change.
