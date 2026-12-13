## ADDED Requirements

### Requirement: Stack tools with honest hints

The provider SHALL publish `create_stack` and `move_stack` with no hint, `update_stack` destructive and idempotent, and `delete_stack` destructive.

#### Scenario: Stack tools and hints

- **WHEN** a user with the Deck app enabled lists tools
- **THEN** the list also holds `deck_create_stack`, `deck_update_stack`, `deck_move_stack` and `deck_delete_stack`
- **AND** their `[readOnly, destructive]` hints are `create_stack [false, false]`, `update_stack [false, true]`, `move_stack [false, false]`, `delete_stack [false, true]`

### Requirement: Create a stack

`deck_create_stack` SHALL require `boardId` and `title` (at most 100 characters), take `order`, add the stack at that position or, without `order`, after the board's last stack, and return it as `{id, boardId, title, order}`.

#### Scenario: Create a stack

- **GIVEN** the board `Plans` with stacks `To do` and `Done`
- **WHEN** a user calls `deck_create_stack` with that board's id and title `Paused`
- **THEN** the result has a new `id` and that title
- **AND** `deck_list_cards` lists `To do`, `Done`, then `Paused`

### Requirement: Rename a stack

`deck_update_stack` SHALL require `id` and `title`, change the stack's title, keep its board and position, and return it.

#### Scenario: Rename a stack

- **WHEN** a user calls `deck_update_stack` with the id of `To do` and title `Upcoming`
- **THEN** the result has title `Upcoming` and the same `order`

### Requirement: Move a stack

`deck_move_stack` SHALL require `id` and `order` (0 is the first position), move the stack there among the board's stacks as Deck does, and return it. An `order` past the last stack SHALL put it last.

#### Scenario: Move a stack

- **GIVEN** the board `Plans` with stacks `To do`, `Done` and `Paused`
- **WHEN** a user calls `deck_move_stack` with the id of `Done` and order `2`
- **THEN** `deck_list_cards` lists `To do`, `Paused`, then `Done`

### Requirement: Delete a stack

`deck_delete_stack` SHALL require `id`, delete the stack and its cards as Deck does (Deck can restore it), and return `{"deleted": <id>}`.

#### Scenario: Delete a stack

- **WHEN** a user calls `deck_delete_stack` with a stack's id
- **THEN** the result is `{"deleted": <id>}`
- **AND** `deck_list_cards` no longer lists it
