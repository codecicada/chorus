# security-model Specification

## ADDED Requirements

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
