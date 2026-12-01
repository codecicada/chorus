# Spec Delta

## ADDED Requirements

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

## MODIFIED Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish six board and card tools: `list_boards` and `list_cards` readOnly, `create_card` and `move_card` with no hint, `update_card` destructive and idempotent, and `delete_card` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the Deck board and card tools are `deck_list_boards`, `deck_list_cards`, `deck_create_card`, `deck_update_card`, `deck_move_card` and `deck_delete_card`
- **AND** their `[readOnly, destructive]` hints are `list_boards [true, false]`, `list_cards [true, false]`, `create_card [false, false]`, `update_card [false, true]`, `move_card [false, false]`, `delete_card [false, true]`
