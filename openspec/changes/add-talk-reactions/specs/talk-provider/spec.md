## MODIFIED Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish six conversation and message tools: `list_conversations` and `list_messages` readOnly, `send_message` with no hint, `mark_as_read` idempotent, `edit_message` destructive and idempotent, and `delete_message` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the Talk conversation and message tools are `spreed_list_conversations`, `spreed_list_messages`, `spreed_send_message`, `spreed_mark_as_read`, `spreed_edit_message` and `spreed_delete_message`
- **AND** their `[readOnly, destructive]` hints are `list_conversations [true, false]`, `list_messages [true, false]`, `send_message [false, false]`, `mark_as_read [false, false]`, `edit_message [false, true]`, `delete_message [false, true]`

### Requirement: Message fields

A message SHALL be returned as `{id, author, authorName, message, created, replyTo, reactions, myReactions}`, where `message` is plain text with mentions written as `@` and the display name, `created` is ISO 8601 in the user's time zone, `replyTo` is the parent message's id or `null`, `reactions` is an object from each emoji to the number of people who reacted with it, and `myReactions` lists the emoji the user reacted with.

#### Scenario: Mention

- **GIVEN** a message `Hi @alice` where `alice` has the display name `Alice`
- **WHEN** a user calls `spreed_list_messages`
- **THEN** that message's `message` is `Hi @Alice`

#### Scenario: Reactions on a message

- **GIVEN** a message that `alice` and the user reacted to with 👍
- **WHEN** the user calls `spreed_list_messages`
- **THEN** that message's `reactions` is `{"👍": 2}` and its `myReactions` is `["👍"]`

#### Scenario: No reactions

- **GIVEN** a message nobody reacted to
- **WHEN** a user calls `spreed_list_messages`
- **THEN** that message's `reactions` is `{}` and its `myReactions` is `[]`

## ADDED Requirements

### Requirement: Reaction tools with honest hints

The provider SHALL publish `add_reaction` idempotent and `remove_reaction` with no hint, both with `openWorld` true.

#### Scenario: Reaction tools and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the list also holds `spreed_add_reaction` and `spreed_remove_reaction`
- **AND** their `[readOnly, destructive, idempotent]` hints are `add_reaction [false, false, true]`, `remove_reaction [false, false, false]`

### Requirement: Add a reaction

`spreed_add_reaction` SHALL require `token`, `messageId` and `reaction` (one emoji), add the user's reaction to the message as Talk does, and return the message. A reaction the user already gave SHALL change nothing and still return the message.

#### Scenario: React

- **WHEN** a user calls `spreed_add_reaction` with a message's token and id and reaction 👍
- **THEN** the result is that message, with 👍 in `reactions` and `myReactions`

#### Scenario: React twice

- **GIVEN** a message the user reacted to with 👍
- **WHEN** the user calls `spreed_add_reaction` with 👍 again
- **THEN** the result's `reactions` still counts the user once for 👍

### Requirement: Remove a reaction

`spreed_remove_reaction` SHALL require `token`, `messageId` and `reaction`, remove the user's own reaction as Talk does, and return the message. A reaction the user did not give SHALL give `Not found: reaction <reaction> on message <id>`.

#### Scenario: Take a reaction back

- **GIVEN** a message the user reacted to with 👍
- **WHEN** the user calls `spreed_remove_reaction` with 👍
- **THEN** the result's `myReactions` no longer holds 👍

#### Scenario: Reaction not given

- **WHEN** a user calls `spreed_remove_reaction` with 🎉 on a message they did not react to with 🎉
- **THEN** the client gets the tool error `Not found: reaction 🎉 on message <id>`

### Requirement: Reactions follow Talk's rules

Adding and removing a reaction SHALL give `Read-only: conversation <token>` in a read-only or changelog conversation, and `Not permitted: conversation <token>` while the user waits in the lobby or lacks Talk's react permission. A message that is not in the conversation SHALL give `Not found: message <id>`, a system or deleted message `Not a chat message: <id>`, and a `reaction` that is not a single emoji `Not a single emoji: <reaction>`.

#### Scenario: Not an emoji

- **WHEN** a user calls `spreed_add_reaction` with reaction `ok`
- **THEN** the client gets the tool error `Not a single emoji: ok`

#### Scenario: Message of another conversation

- **GIVEN** a message in a conversation the user is not part of
- **WHEN** the user calls `spreed_add_reaction` with the token of their own conversation and that message's id
- **THEN** the client gets the tool error `Not found: message <id>`

#### Scenario: No react permission

- **GIVEN** a conversation where a moderator took the user's react permission
- **WHEN** the user calls `spreed_add_reaction` in it
- **THEN** the client gets the tool error `Not permitted: conversation <token>`
