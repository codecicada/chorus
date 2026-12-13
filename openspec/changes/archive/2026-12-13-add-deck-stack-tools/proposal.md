# Proposal

- Four stack (column) tools: `deck_create_stack`, `deck_update_stack` (rename),
  `deck_move_stack` (reorder) and `deck_delete_stack`, through Deck's own `StackService` and checks.
- Each returns the stack as `{id, boardId, title, order}`; delete returns `{"deleted": <id>}`.
- Delete is destructive and soft, as `deck_delete_card`: Deck can restore the stack.

## Why

Clients can work cards but not columns: reordering, renaming or adding a column needs Deck's web
interface.

## What Changes

- Four tools in `lib/Providers/Deck/`, a Deck stub, smoke, README and CHANGELOG.

## Non-goals

- No board create, rename or delete, no done-column setting, no restore of deleted stacks.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: the stack tools.

## Impact

`lib/Providers/Deck/`, `tests/stubs/OCA/Deck/`, smoke, README tools table.
