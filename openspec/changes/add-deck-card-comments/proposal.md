# Proposal

- Four Deck tools for card comments: list, add, update and delete.
- Through Deck's own `CommentService`: its permission checks, author-only edits and length limit.
- Requested from another session: a comment on card 82 had to go into the description.

## Why

Chorus could read and change Deck cards but not their comments, where people discuss the work.

## What Changes

- `deck_list_comments`, `deck_add_comment`, `deck_update_comment`, `deck_delete_comment`.
- Stub of `CommentService` for unit tests; smoke round trip; CHANGELOG.

## Non-goals

- No mentions handling beyond what Deck does with `@user` in the text. No comment reactions.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: comment tools; the existing tool list names the card tools.

## Impact

`lib/Providers/Deck/DeckToolProvider.php`, `tests/stubs/OCA/Deck/`, its test,
`scripts/smoke.sh`, README tool table, CHANGELOG.
