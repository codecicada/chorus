## MODIFIED Requirements

### Requirement: Boards and cards

`deck_list_boards` SHALL return the user's boards that are not deleted, as `{id, title, color, archived}`. `deck_list_cards` SHALL require `boardId` and return the board's stacks in order as `{id, title, cards}`, each card as `{id, stackId, title, description, duedate, done, archived, labels, assignedUsers}`, where `duedate` is ISO 8601 or `null`, `done` a boolean, `labels` a list of titles and `assignedUsers` a list of user ids. Archived cards SHALL NOT be listed.

#### Scenario: List a board

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.items` holds `To do` with the card `Write spec`, then `Done` with no cards

#### Scenario: Assigned users

- **GIVEN** the card `Write spec` is assigned to `alice`
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `assignedUsers` `["alice"]`

## ADDED Requirements

### Requirement: Assignment tools with honest hints

The provider SHALL publish `assign_user` and `unassign_user`, both idempotent and neither readOnly nor destructive.

#### Scenario: Assignment tools and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the list also holds `deck_assign_user` and `deck_unassign_user`
- **AND** both have `[readOnly, destructive, idempotent]` `[false, false, true]`

### Requirement: Assign users to a card

`deck_assign_user` and `deck_unassign_user` SHALL require `cardId` and `userId`, find the card's board themselves, assign or remove that user through Deck with Deck's checks, and return the card. Assigning a user already assigned, or removing one who is not, SHALL return the card unchanged. A user who cannot reach the board SHALL give Deck's error `The user is not part of the board`.

#### Scenario: Assign a user

- **WHEN** a user calls `deck_assign_user` with a card's id and `userId` `alice`, a member of the board
- **THEN** the result is the card, with `alice` in `assignedUsers`

#### Scenario: Assign twice

- **GIVEN** `alice` is assigned to the card
- **WHEN** a user calls `deck_assign_user` with that card and `alice` again
- **THEN** the result is the card, with `assignedUsers` `["alice"]`

#### Scenario: Remove a user

- **GIVEN** `alice` is assigned to the card
- **WHEN** a user calls `deck_unassign_user` with that card and `alice`
- **THEN** the result is the card, without `alice` in `assignedUsers`

#### Scenario: Not on the board

- **WHEN** a user calls `deck_assign_user` with a card's id and a user who cannot reach its board
- **THEN** the client gets the tool error `The user is not part of the board`
