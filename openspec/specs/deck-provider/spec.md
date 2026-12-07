# deck-provider Specification

## Purpose

The Deck provider lets MCP clients read the signed-in user's Deck boards and work their cards.
Chorus bundles it under the app id `deck`.

## Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish six board and card tools: `list_boards` and `list_cards` readOnly, `create_card` and `move_card` with no hint, `update_card` destructive and idempotent, and `delete_card` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the Deck board and card tools are `deck_list_boards`, `deck_list_cards`, `deck_create_card`, `deck_update_card`, `deck_move_card` and `deck_delete_card`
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

`deck_list_boards` SHALL return the user's boards that are not deleted, as `{id, title, color, archived}`. `deck_list_cards` SHALL require `boardId` and return under `items` the board's stacks in order as `{id, title, cards}`, each card as `{id, stackId, title, description, duedate, done, archived, labels, assignedUsers}`, where `duedate` is ISO 8601 or `null`, `done` a boolean, `labels` a list of titles and `assignedUsers` a list of user ids. Archived cards SHALL NOT be listed.

#### Scenario: List a board

- **GIVEN** the board `Plans` with stacks `To do` holding card `Write spec`, and `Done`
- **WHEN** a user calls `deck_list_cards` with that board's id
- **THEN** `structuredContent.items` holds `To do` with the card `Write spec`, then `Done` with no cards

#### Scenario: Assigned users

- **GIVEN** the card `Write spec` is assigned to `alice`
- **WHEN** a user calls `deck_list_cards` with its board's id
- **THEN** the card has `assignedUsers` `["alice"]`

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

- **GIVEN** a user whose time zone is `America/New_York`
- **WHEN** the user calls `deck_create_card` with duedate `2030-01-10`
- **THEN** the result has `duedate` `2030-01-10T00:00:00-05:00`

#### Scenario: Due date in the user's zone

- **GIVEN** a user whose time zone is `America/New_York` and a card due at `2030-01-10T17:00:00Z`
- **WHEN** the user calls `deck_list_cards`
- **THEN** the card has `duedate` `2030-01-10T12:00:00-05:00`

### Requirement: Comment tools with honest hints

The provider SHALL publish `list_comments` readOnly, `add_comment` with no hint, `update_comment` destructive and idempotent, and `delete_comment` destructive.

#### Scenario: Comment tools and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the list also holds `deck_list_comments`, `deck_add_comment`, `deck_update_comment` and `deck_delete_comment`
- **AND** their `[readOnly, destructive]` hints are `list_comments [true, false]`, `add_comment [false, false]`, `update_comment [false, true]`, `delete_comment [false, true]`

### Requirement: Card comments

A comment SHALL be returned as `{id, cardId, message, author, authorName, created, replyTo}`, where `created` is ISO 8601 and `replyTo` is the parent comment's id or `null`. `deck_list_comments` SHALL require `cardId`, take `limit` (1 to 200, default 50), and return the card's comments newest first. Deck's checks SHALL apply as for the card tools.

#### Scenario: List comments

- **GIVEN** a card with the comments `first` then `second`
- **WHEN** a user calls `deck_list_comments` with its id
- **THEN** `structuredContent.items` holds `second` then `first`

### Requirement: Write comments

`deck_add_comment` SHALL require `cardId` and `message`, take `replyTo`, and return the new comment. `deck_update_comment` SHALL require `cardId`, `commentId` and `message`, and return the comment. `deck_delete_comment` SHALL require `cardId` and `commentId`, and return `{"deleted": <commentId>}`. Only a comment's author MAY update or delete it.

#### Scenario: Add a comment

- **WHEN** a user calls `deck_add_comment` with a card's id and message `Waiting on review`
- **THEN** the result has a new `id`, that message and the user as `author`

#### Scenario: Someone else's comment

- **GIVEN** a comment written by another user
- **WHEN** a user calls `deck_update_comment` on it
- **THEN** the client gets the tool error `Only authors are allowed to edit their comment.`

#### Scenario: Reply to a comment

- **GIVEN** a comment with id `7` on a card
- **WHEN** a user calls `deck_add_comment` with that card, message `Done` and replyTo `7`
- **THEN** the result has `replyTo` `7`

#### Scenario: Delete a comment

- **WHEN** the author calls `deck_delete_comment` with a comment's card and id
- **THEN** the result is `{"deleted": <id>}`
- **AND** `deck_list_comments` no longer lists it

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
