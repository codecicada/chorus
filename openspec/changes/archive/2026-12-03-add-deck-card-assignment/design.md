# Design

## Context

The seam is `DeckToolProvider`, which calls Deck's internal services because Deck has no OCP API.
Deck's `OCA\Deck\Service\AssignmentService` (the same on 1.18.7 and 1.19.3) has
`assignUser(int $cardId, string $userId, int $type = 0)` and `unassignUser(...)`. They check edit
permission on the card's board, that the user can reach the board (directly, or through the one
group or team the id names), and send Deck's own notification and activity. They refuse with
`StatusException` subclasses:

- `The user is already assigned to the card` (400);
- `The user is not part of the board` (400, also for an unknown user);
- `No assignment for <id>found.` (404).

Deck's REST API wants the board and stack in the path. The service needs only the card id.

A card's JSON, from `StackService::findAll()` and from `CardService::find()`, holds
`assignedUsers`: `[{participant: {uid, displayname, type}, type}]`, where type 0 is a user.

## Decision

1. **Card id and user id only** ("Assign users to a card"). The service finds the board itself, so
   the tools need no board or stack argument.
2. **Idempotent.** Assigning a user already on the card, or removing one who is not, returns the
   card unchanged instead of Deck's error: a client that retries, or checks first, should not see
   a failure for a state it wanted. The provider decides this from the card's `assignedUsers`
   before calling Deck, so Deck's messages for those two cases never reach the client.
3. **Write, not delete.** Neither tool is destructive: an assignment is put back with one call. So
   both need the `write` grant ("Assignment tools with honest hints").
4. **`assignedUsers` is a list of user ids** on every card result ("Boards and cards"). Group and
   team assignments (types 1 and 7) are left out, as the tools assign users only.

New pieces: an `AssignmentService` stub in `tests/stubs/OCA/Deck/Service/`, and the service as a
constructor argument of `DeckToolProvider`.

## Consequences

- Deck sends its usual "assigned to you" notification, as from its web interface.
- Refusals other than the two idempotent cases keep Deck's message, as for the other Deck tools.

## Alternatives

- **Call Deck's REST API.** Rejected: an HTTP call to itself, with credentials the provider does
  not have.
- **Pass Deck's errors through for the idempotent cases.** Rejected, see decision 2.
