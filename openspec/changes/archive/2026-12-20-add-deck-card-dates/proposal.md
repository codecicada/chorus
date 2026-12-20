# Proposal

- Every card the Deck tools return gains `created`, `lastModified` and `doneAt`.
- All three are ISO 8601 in the user's time zone, as `duedate`; `doneAt` is `null` until done.
- `done` stays a boolean, so existing clients keep working.

## Why

A client cannot tell a card's age: `fields()` drops Deck's dates and turns `done` into a boolean.

## What Changes

- Three fields in `fields()` in `lib/Providers/Deck/DeckToolProvider.php`, the Card stub, unit tests, smoke, CHANGELOG.
- The `deck_list_cards` description warns that Deck also updates `lastModified` when it reorders a column's cards.

## Non-goals

- No date filter or sort on `deck_list_cards`.
- No dates on boards or stacks.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: the card shape gains three dates, in a new requirement.

## Impact

`lib/Providers/Deck/`, `tests/stubs/OCA/Deck/Db/Card.php`, unit tests, smoke, CHANGELOG.
