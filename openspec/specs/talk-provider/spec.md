# talk-provider Specification

## Purpose

The Talk provider lets MCP clients read and write the signed-in user's Talk chats. Chorus bundles
it under Talk's app id `spreed`, so its tools are published as `spreed_<name>`.

## Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish six conversation and message tools: `list_conversations` and `list_messages` readOnly, `send_message` with no hint, `mark_as_read` idempotent, `edit_message` destructive and idempotent, and `delete_message` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the Talk conversation and message tools are `spreed_list_conversations`, `spreed_list_messages`, `spreed_send_message`, `spreed_mark_as_read`, `spreed_edit_message` and `spreed_delete_message`
- **AND** their `[readOnly, destructive]` hints are `list_conversations [true, false]`, `list_messages [true, false]`, `send_message [false, false]`, `mark_as_read [false, false]`, `edit_message [false, true]`, `delete_message [false, true]`

### Requirement: Conversations

`spreed_list_conversations` SHALL return the conversations the user takes part in, most recent activity first, each as `{token, name, type, unread, unreadMention, lastActivity, readOnly}`. `type` SHALL be one of `one-to-one`, `group`, `public`, `changelog` and `note-to-self`. `lastActivity` SHALL be ISO 8601 or `null`. `readOnly` SHALL be `true` for a read-only or changelog conversation. Federated conversations SHALL NOT be listed.

#### Scenario: List conversations

- **GIVEN** a group conversation `Team` with one message the user has not read
- **WHEN** the user calls `spreed_list_conversations`
- **THEN** `structuredContent.items` holds `Team` with type `group` and `unread` `1`

### Requirement: Talk's access rules apply

Every tool except `spreed_list_conversations` SHALL require `token` and act as the calling user. A token the user is not a participant of SHALL give the tool error `Not found: conversation <token>`, and a federated conversation `Not supported: federated conversation <token>`.

#### Scenario: Unknown conversation

- **WHEN** a user calls `spreed_list_messages` with token `nosuchroom`
- **THEN** the client gets the tool error `Not found: conversation nosuchroom`

### Requirement: Talk's chat rules apply

Sending, editing and deleting SHALL give `Read-only: conversation <token>` in a read-only or changelog conversation, and `Not permitted: conversation <token>` when the user lacks Talk's chat permission. Listing messages, sending, editing and deleting SHALL give `Not permitted: conversation <token>` while the user waits in the lobby.

#### Scenario: Read-only conversation

- **GIVEN** a conversation a moderator set to read-only
- **WHEN** a user calls `spreed_send_message` in it
- **THEN** the client gets the tool error `Read-only: conversation <token>`

### Requirement: Read messages

`spreed_list_messages` SHALL take `limit` (1 to 200, default 50) and `before` (a message id), and return up to `limit` chat messages from before `before`, or the latest, oldest first. System messages, deleted messages and expired messages SHALL NOT be listed. Listing SHALL NOT change the read marker.

#### Scenario: List messages

- **GIVEN** a conversation with the messages `first` then `second`
- **WHEN** a user calls `spreed_list_messages` with its token
- **THEN** `structuredContent.items` ends with `first` then `second`

#### Scenario: Older messages

- **GIVEN** a conversation with the messages `first` then `second`
- **WHEN** a user calls `spreed_list_messages` with `before` the id of `second`
- **THEN** `structuredContent.items` ends with `first` and does not hold `second`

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

### Requirement: Send a message

`spreed_send_message` SHALL require `token` and `message` (1 to 32000 characters), take `replyTo` (a message id in the same conversation), post the message as the user, and return it. A `replyTo` that is not a chat message of that conversation SHALL give `Not found: message <id>`.

#### Scenario: Send a message

- **WHEN** a user calls `spreed_send_message` with a token and message `Hello from Chorus`
- **THEN** the result has a new `id`, that message and the user as `author`

#### Scenario: Reply to a message

- **GIVEN** a message with id `7` in a conversation
- **WHEN** a user calls `spreed_send_message` with that token, message `Done` and replyTo `7`
- **THEN** the result has `replyTo` `7`

### Requirement: Mark a conversation read

`spreed_mark_as_read` SHALL require `token`, move the user's read marker to the conversation's last message, clear the user's mention notifications in it, and return the conversation.

#### Scenario: Mark read

- **GIVEN** a conversation with unread messages
- **WHEN** a user calls `spreed_mark_as_read` with its token
- **THEN** the result has `unread` `0`

### Requirement: Edit and delete messages

`spreed_edit_message` SHALL require `token`, `messageId` and `message`, replace the text, and return the message. `spreed_delete_message` SHALL require `token` and `messageId`, delete the message as Talk does, and return `{"deleted": <messageId>}`.

#### Scenario: Edit a message

- **WHEN** the author calls `spreed_edit_message` with a message's token and id and message `Hello again`
- **THEN** the result has that message

#### Scenario: Delete a message

- **WHEN** the author calls `spreed_delete_message` with a message's token and id
- **THEN** the result is `{"deleted": <id>}`
- **AND** `spreed_list_messages` no longer lists it

### Requirement: Who may change a message

Only the author, or a moderator outside a one-to-one conversation, MAY edit or delete a message; anyone else SHALL get `Not permitted: message <id>`. A system or deleted message SHALL give `Not a chat message: <id>`. An edit of a message older than 24 hours outside a note-to-self conversation SHALL give `Too old to edit: message <id>`.

#### Scenario: Someone else's message

- **GIVEN** a message written by another user in a one-to-one conversation
- **WHEN** a user calls `spreed_delete_message` on it
- **THEN** the client gets the tool error `Not permitted: message <id>`

#### Scenario: System message

- **WHEN** a user calls `spreed_edit_message` on the system message that says the conversation was created
- **THEN** the client gets the tool error `Not a chat message: <id>`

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

### Requirement: Conversation creation tool with honest hints

The provider SHALL publish `create_conversation` with no hint and `openWorld` true.

#### Scenario: Creation tool and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the list also holds `spreed_create_conversation`
- **AND** its `[readOnly, destructive, idempotent, openWorld]` hints are `[false, false, false, true]`

### Requirement: Create a group conversation

`spreed_create_conversation` SHALL take `type` `group` (the default) or `one-to-one`, and `participants`, a list of user ids. For `group` it SHALL require `name` (1 to 255 characters after trimming), take at most 50 participants, create a group conversation with the user as owner and the participants as members, with Talk's admin defaults and forced settings, and return it in the shape `spreed_list_conversations` uses. The user's own id among the participants SHALL be ignored.

#### Scenario: Create a group conversation

- **WHEN** `alice` calls `spreed_create_conversation` with name `Launch` and participants `["bob"]`
- **THEN** the result has name `Launch`, type `group` and a `token`
- **AND** `bob` sees `Launch` in `spreed_list_conversations`

### Requirement: Open a one-to-one conversation

For `one-to-one`, `spreed_create_conversation` SHALL take exactly one other user in `participants`, ignore `name`, and return the user's one-to-one conversation with that user, creating it only when there is none.

#### Scenario: Open a one-to-one conversation twice

- **WHEN** `alice` calls `spreed_create_conversation` with type `one-to-one` and participants `["bob"]` twice
- **THEN** both results have type `one-to-one` and the same `token`

### Requirement: Conversation creation follows Talk's rules

A user Talk does not let start conversations SHALL get `Not permitted: creating conversations` for a group. An unknown user id, Talk's bridge bot, or for a one-to-one a user Nextcloud's sharing rules hide from the user SHALL give `Not found: user <id>`. A one-to-one without exactly one other user SHALL give `A one-to-one conversation needs exactly one other user`. Every refusal SHALL create nothing.

#### Scenario: Unknown participant

- **WHEN** `alice` calls `spreed_create_conversation` with name `Launch` and participants `["bob", "nosuchuser"]`
- **THEN** the client gets the tool error `Not found: user nosuchuser`
- **AND** no conversation named `Launch` was created

#### Scenario: Creation restricted to a group

- **GIVEN** Talk lets only the group `admin` start conversations, and `bob` is not in it
- **WHEN** `bob` calls `spreed_create_conversation` with name `Launch`
- **THEN** the client gets the tool error `Not permitted: creating conversations`
