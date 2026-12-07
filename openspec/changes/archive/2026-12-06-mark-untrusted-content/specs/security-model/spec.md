## ADDED Requirements

### Requirement: Bundled tools mark text by other people

A bundled tool whose result can hold text written by someone other than the user SHALL name those fields in `untrusted`: messages, comments, titles, names, descriptions, notes, bodies and contents that other participants, members, sharers, organisers, guests or feed authors can write, and their display names where those people choose them.

#### Scenario: Talk messages

- **WHEN** a user lists tools
- **THEN** `spreed_list_messages` has `untrusted` `items[].message` and `items[].authorName`

#### Scenario: Feed items

- **WHEN** a user lists tools
- **THEN** `news_read_item` has `untrusted` `title`, `url`, `author`, `excerpt` and `body`

#### Scenario: A file's text

- **WHEN** a user lists tools
- **THEN** `files_read` has `untrusted` `*`

#### Scenario: Only the user's own data

- **WHEN** a user lists tools
- **THEN** `files_write`, `news_mark_read` and `deck_delete_card` have no `untrusted` fields

### Requirement: Open-world hints of bundled tools

A bundled tool SHALL set `openWorld` when it makes a request outside the instance, or sends a message, mail or notification to other people. A calendar tool whose write can send scheduling mail SHALL say so in its description.

#### Scenario: Outside the instance

- **WHEN** a user lists tools
- **THEN** `news_add_feed`, `calendar_update_event` and `calendar_delete_event` carry `openWorldHint` `true`

#### Scenario: Other people

- **WHEN** a user lists tools
- **THEN** `spreed_send_message`, `files_sharing_share`, `deck_add_comment` and `deck_assign_user` carry `openWorldHint` `true`

#### Scenario: Within the user's own data

- **WHEN** a user lists tools
- **THEN** `files_read`, `notes_update` and `calendar_create_event` carry `openWorldHint` `false`
