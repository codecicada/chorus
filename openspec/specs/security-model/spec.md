# security-model Specification

## Purpose

What Chorus guarantees about who can use it and what its tools may do, and what an admin decides
before opening Chorus to more users. The details live in `mcp-endpoint`, `oauth`, `grants` and
`provider-contract`; this capability states the model they implement.

## Requirements

### Requirement: Nextcloud decides who reaches Chorus

Only users for whom Nextcloud enables the `chorus` app SHALL use the MCP endpoint. An admin SHALL choose them with Nextcloud's own app enablement (all users or chosen groups). A signed-in user without the app SHALL get HTTP 412 at the endpoint, whatever their credential.

#### Scenario: User outside the enabled groups

- **GIVEN** Chorus is enabled for group `chorus` only, and `bob` is not in it
- **WHEN** `bob` POSTs `ping` with an app password
- **THEN** the response status is 412

### Requirement: Tools act as the user

Every tool SHALL act as the signed-in user, with Nextcloud's own permission checks. Grants SHALL only narrow which tools a user can reach; nothing in Chorus SHALL widen what the user can do in Nextcloud. A provider that calls another app's internal classes SHALL repeat that app's permission checks.

#### Scenario: Another user's file

- **GIVEN** `alice` has grant `delete` on `files`, and `bob`'s file `notes.txt` is not shared with her
- **WHEN** `alice` calls `files_read` on `notes.txt`
- **THEN** the result is an error and holds none of `bob`'s content

### Requirement: Credentials

Clients SHALL sign in with a Nextcloud app password or, when an admin turned OAuth on, with a Chorus access token. Chorus SHALL never receive or store a user's login password through its own routes, and its tokens SHALL work only at the MCP endpoint. A change or reset of the user's password, and disabling the user, SHALL end every Chorus token of the user.

#### Scenario: A Chorus token elsewhere

- **GIVEN** OAuth is on and a client holds a Chorus access token of `alice`
- **WHEN** it sends the token to Nextcloud's WebDAV
- **THEN** the response status is 401

#### Scenario: Password reset ends Chorus tokens

- **GIVEN** OAuth is on and a client holds Chorus tokens of `alice`
- **WHEN** an admin resets `alice`'s password
- **THEN** neither the access token nor the refresh token works

### Requirement: Opening Chorus to more users

Enabling Chorus for more users SHALL give them nothing beyond the effective grants. With the fallback grant `none`, a user with Chorus and no grant SHALL be listed no tool, and an app a later release adds SHALL stay hidden until granted.

#### Scenario: Open to everyone with fallback none

- **GIVEN** the fallback grant is `none`, Chorus is enabled for all users, and only group `staff` has a grant (`read` on `files`)
- **WHEN** `carol`, who is not in `staff`, sends `tools/list`
- **THEN** the result holds no tool

### Requirement: Content a share withholds

A tool that reads the content of a file in a share whose content the user may not see SHALL refuse it with a tool error, as Nextcloud's WebDAV does, and SHALL write nothing first. The user may not see the content when the share has download disabled and the admin setting `shareapi_allow_view_without_download` is off (`IShare::canSeeContent()` is false).

#### Scenario: Download disabled, view without download off

- **GIVEN** `bob` shares `secret.md` with `alice` with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** `alice` calls `files_read` on `secret.md`
- **THEN** the result is an error and holds none of the file's content

#### Scenario: Download disabled, view without download on

- **GIVEN** `bob` shares `secret.md` with `alice` with download disabled, and `shareapi_allow_view_without_download` is on
- **WHEN** `alice` calls `files_read` on `secret.md`
- **THEN** the client gets the file's content

### Requirement: Destructive hints of bundled tools

A bundled provider SHALL set `destructive` on a tool that deletes data, replaces data the client cannot restore with the provider's own tools, or hands data to another person. A change the client can undo with the provider's tools, such as a rename, a move or marking chosen items read, SHALL NOT need `destructive`.

#### Scenario: Sharing hands data to another person

- **WHEN** a user lists tools
- **THEN** `files_sharing_share` and `files_sharing_update_share` carry `destructiveHint` `true`

#### Scenario: Restorable changes stay at write

- **WHEN** a user lists tools
- **THEN** `news_rename_feed`, `news_move_feed`, `news_mark_read` and `deck_move_card` carry `destructiveHint` `false`

#### Scenario: Unrestorable bulk change

- **WHEN** a user lists tools
- **THEN** `news_mark_all_read` carries `destructiveHint` `true`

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

### Requirement: Limits on clients

A user SHALL be able to limit each client to a level, whether it signs in with OAuth or an app password. No client SHALL be able to change a limit with its own credential. The limit of an app password SHALL cover Chorus only, as the app password keeps opening WebDAV and Nextcloud's other APIs, so a Chorus token is the stronger limit.

#### Scenario: A limited app password elsewhere

- **GIVEN** `alice` limited an app password to `read` in Chorus
- **WHEN** its client uploads a file over Nextcloud's WebDAV
- **THEN** Nextcloud accepts it

### Requirement: Logged arguments of bundled tools

A bundled tool SHALL name in `loggedArguments` only arguments that say what the call is about: a path, an id, a calendar, an address book, or the user or group it concerns. It SHALL NOT name an argument that can hold content, a title, a search term, a message, or an address or token that gives access by itself. A path is a target also when the call creates the file.

#### Scenario: Content is not named

- **WHEN** the bundled providers list their tools
- **THEN** `files_write` logs `path` and not `content`, and `notes_create` logs nothing

#### Scenario: Search terms are not named

- **WHEN** the bundled providers list their tools
- **THEN** `chorus_search` logs nothing, and `files_search` logs `path` only

#### Scenario: Access by itself

- **WHEN** the bundled providers list their tools
- **THEN** `news_add_feed` does not log `url`, whose address can hold a key
- **AND** no `spreed_` tool logs `token`, which can be a join link

#### Scenario: A marker through every other argument

- **WHEN** each bundled tool is called with a marker in every argument outside its `loggedArguments`
- **THEN** no entry and no audit event holds the marker

### Requirement: The call log is for the user, not for clients

The log of tool calls SHALL be readable by the user it belongs to and by none of the user's MCP clients that sign in with an app password or a Chorus token, so one client cannot learn what another did. No client SHALL be able to delete or change an entry through Chorus.

#### Scenario: A client asks for the log

- **GIVEN** a client holds an app password or a Chorus token of `alice`
- **WHEN** it requests `alice`'s tool calls
- **THEN** it gets 403 or 401, and no entry
