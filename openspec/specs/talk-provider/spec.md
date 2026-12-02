# talk-provider Specification

## Purpose

The Talk provider lets MCP clients read and write the signed-in user's Talk chats. Chorus bundles
it under Talk's app id `spreed`, so its tools are published as `spreed_<name>`.

## Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish `list_conversations` and `list_messages` readOnly, `send_message` with no hint, `mark_as_read` idempotent, `edit_message` destructive and idempotent, and `delete_message` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the Talk tools are `spreed_list_conversations`, `spreed_list_messages`, `spreed_send_message`, `spreed_mark_as_read`, `spreed_edit_message` and `spreed_delete_message`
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

A message SHALL be returned as `{id, author, authorName, message, created, replyTo}`, where `message` is plain text with mentions written as `@` and the display name, `created` is ISO 8601 in the user's time zone and `replyTo` is the parent message's id or `null`.

#### Scenario: Mention

- **GIVEN** a message `Hi @alice` where `alice` has the display name `Alice`
- **WHEN** a user calls `spreed_list_messages`
- **THEN** that message's `message` is `Hi @Alice`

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
