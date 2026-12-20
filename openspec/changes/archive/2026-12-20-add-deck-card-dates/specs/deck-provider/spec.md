## MODIFIED Requirements

### Requirement: Boards and cards

`deck_list_boards` SHALL return the user's boards that are not deleted, as `{id, title, color, archived}`. `deck_list_cards` SHALL require `boardId` and return under `items` the board's stacks in order as `{id, title, cards}`, each card as `{id, stackId, title, description, duedate, done, archived, labels, assignedUsers, created, lastModified, doneAt}`, where `duedate` is ISO 8601 or `null`, `done` a boolean, `labels` titles and `assignedUsers` user ids. Archived cards SHALL NOT be listed.

#### Scenario: List a board

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.items` holds `To do` with the card `Write spec`, then `Done` with no cards

#### Scenario: Assigned users

- **GIVEN** the card `Write spec` is assigned to `alice`
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `assignedUsers` `["alice"]`

## ADDED Requirements

### Requirement: Cards carry their dates

Each card the Deck tools return SHALL carry `created`, `lastModified` and `doneAt` as ISO 8601 in the user's time zone, with `doneAt` `null` while the card is not done.

#### Scenario: Card dates

- **GIVEN** the user's time zone is `America/Toronto` and a card created at `2026-12-01T15:00:00Z`, last modified at `2026-12-02T15:00:00Z` and done at `2026-12-03T15:00:00Z`
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `created` `2026-12-01T10:00:00-05:00`, `lastModified` `2026-12-02T10:00:00-05:00`, `doneAt` `2026-12-03T10:00:00-05:00` and `done` `true`

#### Scenario: A card not done

- **GIVEN** a card that is not done
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `doneAt` `null` and `done` `false`
