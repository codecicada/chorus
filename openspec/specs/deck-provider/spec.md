# deck-provider Specification

## Purpose

The Deck provider lets MCP clients read the signed-in user's Deck boards and work their cards.
Chorus bundles it under the app id `deck`.

## Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish `list_boards` and `list_cards` readOnly, `create_card` and `move_card` with no hint, `update_card` destructive and idempotent, and `delete_card` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the Deck tools are `deck_list_boards`, `deck_list_cards`, `deck_create_card`, `deck_update_card`, `deck_move_card` and `deck_delete_card`
- **AND** their `[readOnly, destructive]` hints are `list_boards [true, false]`, `list_cards [true, false]`, `create_card [false, false]`, `update_card [false, true]`, `move_card [false, false]`, `delete_card [false, true]`

### Requirement: Deck's permissions apply

Every tool SHALL act as the calling user with Deck's own board permissions. A board, stack or card that Deck reports missing SHALL give the tool error `Not found: <board|stack|card> <id>`, one it refuses `Not permitted: <board|stack|card> <id>`, and a refusal Deck explains (for example an archived board) Deck's message. Deck refuses a missing card or stack as not permitted.

#### Scenario: Unknown card

- **WHEN** a user calls `deck_update_card` with id `999999` and title `x`
- **THEN** the client gets the tool error `Not permitted: card 999999`

#### Scenario: Unknown board

- **WHEN** a user calls `deck_list_cards` with boardId `999999`
- **THEN** the client gets the tool error `Not found: board 999999`

### Requirement: Boards and cards

`deck_list_boards` SHALL return the user's boards that are not deleted, as `{id, title, color, archived}`. `deck_list_cards` SHALL require `boardId` and return the board's stacks in order as `{id, title, cards}`, each card as `{id, stackId, title, description, duedate, done, archived, labels}`, where `duedate` is ISO 8601 or `null`, `done` a boolean and `labels` a list of titles. Archived cards SHALL NOT be listed.

#### Scenario: List a board

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.items` holds `To do` with the card `Write spec`, then `Done` with no cards

### Requirement: Create a card

`deck_create_card` SHALL require `stackId` and `title`, take `description` and `duedate` (ISO 8601 date or date-time), add the card to the top of the stack, and return it. A bad `duedate` SHALL give the tool error `duedate must be an ISO 8601 date or date-time`.

#### Scenario: Create a card

- **WHEN** a user calls `deck_create_card` with a stack id, title `Write spec` and duedate `2026-12-10`
- **THEN** the result has a new `id`, that title, and a `duedate` on 2026-12-10
- **AND** `deck_list_cards` lists it in that stack

### Requirement: Update a card

`deck_update_card` SHALL require `id`, change only the fields given among `title`, `description`, `duedate` (an empty string clears it), `done` and `archived`, keep every other field of the card, and return it. With no field to change it SHALL give the tool error `Give at least one field to change`.

#### Scenario: Update a card

- **GIVEN** a card with description `draft` and duedate 2026-12-10
- **WHEN** a user calls `deck_update_card` with its id and title `Write the spec`
- **THEN** the result has that title, description `draft` and the same duedate

#### Scenario: Mark a card done

- **WHEN** a user calls `deck_update_card` with a card's id and done `true`
- **THEN** the result has `done` `true`

### Requirement: Move a card

`deck_move_card` SHALL require `id` and `stackId`, take `order` (default `0`, the top), move the card there, and return it.

#### Scenario: Move a card

- **WHEN** a user calls `deck_move_card` with a card's id and the id of the stack `Done`
- **THEN** the result has that `stackId`
- **AND** `deck_list_cards` lists the card under `Done`

### Requirement: Delete a card

`deck_delete_card` SHALL require `id`, delete the card as Deck does (Deck can restore it), and return `{"deleted": <id>}`.

#### Scenario: Delete a card

- **WHEN** a user calls `deck_delete_card` with a card's id
- **THEN** the result is `{"deleted": <id>}`
- **AND** `deck_list_cards` no longer lists it

### Requirement: Due dates are in the user's time zone

A `duedate` without an offset (a date, or a date-time without `Z` or `±hh:mm`) SHALL be read in the calling user's time zone, a date as midnight there. Every Deck tool SHALL return `duedate` as ISO 8601 with the user's offset.

#### Scenario: Date-only due date

- **GIVEN** a user whose time zone is `America/Toronto`
- **WHEN** the user calls `deck_create_card` with duedate `2030-01-10`
- **THEN** the result has `duedate` `2030-01-10T00:00:00-05:00`

#### Scenario: Due date in the user's zone

- **GIVEN** a user whose time zone is `America/Toronto` and a card due at `2030-01-10T17:00:00Z`
- **WHEN** the user calls `deck_list_cards`
- **THEN** the card has `duedate` `2030-01-10T12:00:00-05:00`
