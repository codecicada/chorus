## MODIFIED Requirements

### Requirement: Boards and cards

`deck_list_boards` SHALL return the user's boards that are not deleted, as `{id, title, color, archived}`. `deck_list_cards` SHALL require `boardId` and return under `items` the board's stacks in order as `{id, title, cards}`, each card as `{id, stackId, title, description, duedate, done, archived, labels, assignedUsers}`, where `duedate` is ISO 8601 or `null`, `done` a boolean, `labels` a list of titles and `assignedUsers` a list of user ids. Archived cards SHALL NOT be listed.

#### Scenario: List a board

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.items` holds `To do` with the card `Write spec`, then `Done` with no cards

#### Scenario: Assigned users

- **GIVEN** the card `Write spec` is assigned to `alice`
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `assignedUsers` `["alice"]`

## ADDED Requirements

### Requirement: Bounded card listing

`deck_list_cards` SHALL take `stackId` to list only that stack; a stack not on the board SHALL give the tool error `Not found: stack <id>`. It SHALL list at most 500 cards, filling stacks in order and cards in Deck's order, and list a stack past the cap with no cards. Each `description` SHALL be at most 10,000 characters. `truncated` SHALL be `true` when a cap cut something, else `false`.

#### Scenario: Nothing cut

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.truncated` is `false`

#### Scenario: One stack

- **GIVEN** the board `Plans` with stacks `To do` and `Done`
- **WHEN** a user calls `deck_list_cards` with its id and the `stackId` of `Done`
- **THEN** `structuredContent.items` holds only `Done`

#### Scenario: A stack not on the board

- **WHEN** a user calls `deck_list_cards` with a board's id and `stackId` `999999`
- **THEN** the client gets the tool error `Not found: stack 999999`

#### Scenario: More than 500 cards

- **GIVEN** a board whose first stack holds 400 cards, its second 200, and a third stack
- **WHEN** a user calls `deck_list_cards` with its id
- **THEN** the first stack has 400 cards, the second its first 100, and the third no cards
- **AND** `structuredContent.truncated` is `true`

#### Scenario: A long description

- **GIVEN** a card whose description is 10,050 characters long
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card's `description` is its first 10,000 characters
- **AND** `structuredContent.truncated` is `true`
