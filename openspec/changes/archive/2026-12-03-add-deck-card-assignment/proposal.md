# Proposal

- `deck_assign_user` and `deck_unassign_user` take a card id and a user id, as the other card
  tools take only the card id, and go through Deck's own assignment service and checks.
- Both are idempotent: assigning an assigned user, or removing an absent one, returns the card.
- `deck_list_cards` and every card result carry `assignedUsers`, the assigned user ids.

## Why

Clients could create and move cards but not say who works on them, nor see it.

## What Changes

- Two tools and one card field in `lib/Providers/Deck/`, a Deck stub, smoke.

## Non-goals

- No group or team assignment, no assignment notifications of Chorus's own, no board sharing.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: the assignment tools; cards carry `assignedUsers`.

## Impact

`lib/Providers/Deck/`, `tests/stubs/OCA/Deck/`, smoke, README tools table.
