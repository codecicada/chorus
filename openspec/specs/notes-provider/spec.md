# notes-provider Specification

## Purpose

The Notes provider lets MCP clients read and change the signed-in user's notes from the Notes
app. Chorus bundles it under the app id `notes`.

## Requirements

### Requirement: Five tools with honest hints

The provider SHALL publish `list` and `read` readOnly, `create` with no hint, `update` destructive and idempotent, and `delete` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Notes app enabled lists tools
- **THEN** the Notes tools are `notes_list`, `notes_read`, `notes_create`, `notes_update` and `notes_delete`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]`, `read [true, false]`, `create [false, false]`, `update [false, true]`, `delete [false, true]`

### Requirement: Note fields

A note SHALL be returned as `{id, title, category, favorite, modified, readonly}`, where `id` is an integer, `category` is `""` for none and `modified` is ISO 8601. `notes_read`, `notes_create` and `notes_update` SHALL add `content`. An unknown `id` SHALL give the tool error `Not found: note <id>`.

#### Scenario: Unknown note

- **WHEN** a user calls `notes_read` with id `999999`
- **THEN** the client gets the tool error `Not found: note 999999`

### Requirement: List notes

`notes_list` SHALL take optional `query` (every word must appear in the title, category or content), `category` and `limit` (1 to 200, default 50), and return at most `limit` notes, most recently modified first, without content.

#### Scenario: Search notes

- **GIVEN** the notes `Shopping` (content `milk and eggs`) and `Ideas`
- **WHEN** a user calls `notes_list` with query `milk`
- **THEN** `structuredContent.items` holds `Shopping` only, without `content`

#### Scenario: Filter by category

- **GIVEN** the note `Trip` in category `Travel` and `Ideas` in no category
- **WHEN** a user calls `notes_list` with category `Travel`
- **THEN** `structuredContent.items` holds `Trip` only

### Requirement: Read a note

`notes_read` SHALL require `id` and return the note with its content. A note larger than 1048576 bytes SHALL give the tool error `The note has <size> bytes. This tool reads at most 1048576 bytes.` A note in a share whose content the user may not see SHALL give the tool error `Not permitted: note <id>`.

#### Scenario: Note too large

- **GIVEN** a note of 2000000 bytes
- **WHEN** a user calls `notes_read` with its id
- **THEN** the client gets that tool error and no content

#### Scenario: Note in a share whose content the user may not see

- **GIVEN** a note shared with the user with download disabled, and `shareapi_allow_view_without_download` off
- **WHEN** the user calls `notes_read` with its id
- **THEN** the client gets the tool error `Not permitted: note <id>` and no content

### Requirement: Create a note

`notes_create` SHALL take `title`, `content`, `category` and `favorite`, and require `title` or `content`. `title` and `category` SHALL have `maxLength` 255, `content` 1048576. Without `title`, the title SHALL come from the content as the Notes app makes it. It SHALL return the new note.

#### Scenario: Create a note

- **WHEN** a user calls `notes_create` with title `Shopping`, content `milk` and category `Home`
- **THEN** the result has a new `id`, title `Shopping`, category `Home` and content `milk`
- **AND** `notes_list` returns it

#### Scenario: Title from content

- **WHEN** a user calls `notes_create` with content `# Plan for Monday` and no title
- **THEN** the result has title `Plan for Monday`

#### Scenario: Nothing to create

- **WHEN** a user calls `notes_create` with neither title nor content
- **THEN** the client gets the tool error `Give a title or content`

#### Scenario: Content too long

- **WHEN** a user calls `notes_create` with content of 1048577 characters
- **THEN** the client gets the tool error `content must be at most 1048576 characters long`
- **AND** no note is created

#### Scenario: Title too long

- **WHEN** a user calls `notes_create` with a title of 256 characters
- **THEN** the client gets the tool error `title must be at most 255 characters long`

### Requirement: Update a note

`notes_update` SHALL require `id`, change only the fields given among `title`, `content`, `category` and `favorite`, and return the note. The fields SHALL have the `maxLength` of `notes_create`. With no field to change it SHALL give the tool error `Give at least one field to change`. A read-only note SHALL give the tool error `Note is read-only: <id>`. A note in a share whose content the user may not see SHALL give the tool error `Not permitted: note <id>`, and the note SHALL be unchanged.

#### Scenario: Update a note

- **GIVEN** the note `Shopping` with content `milk` in category `Home`
- **WHEN** a user calls `notes_update` with its id and content `milk, bread`
- **THEN** the result has content `milk, bread`, title `Shopping` and category `Home`

#### Scenario: Read-only note

- **GIVEN** a note shared with the user without edit rights
- **WHEN** the user calls `notes_update` with its id and content `x`
- **THEN** the client gets the tool error `Note is read-only: <id>`

#### Scenario: Note in a share whose content the user may not see

- **GIVEN** a note shared with the user with edit rights and download disabled, and `shareapi_allow_view_without_download` off
- **WHEN** the user calls `notes_update` with its id and title `Renamed`
- **THEN** the client gets the tool error `Not permitted: note <id>`
- **AND** the note is unchanged

#### Scenario: Category too long

- **WHEN** a user calls `notes_update` with an id and a category of 256 characters
- **THEN** the client gets the tool error `category must be at most 255 characters long`
- **AND** the note is unchanged

### Requirement: Delete a note

`notes_delete` SHALL require `id`, delete the note's file (to the Files trash bin when it is enabled), and return `{"deleted": <id>}`. A read-only note SHALL give `Note is read-only: <id>`. A note inside a shared folder with download disabled SHALL give `Not permitted: note <id>`, whatever `shareapi_allow_view_without_download` is, and SHALL stay.

#### Scenario: Delete a note

- **WHEN** a user calls `notes_delete` with the id of a note
- **THEN** the result is `{"deleted": <id>}`
- **AND** `notes_read` with that id gives `Not found: note <id>`

#### Scenario: Note in a shared folder without download

- **GIVEN** a folder of notes shared with the user with delete permission and download disabled
- **WHEN** the user calls `notes_delete` with the id of a note in it
- **THEN** the client gets the tool error `Not permitted: note <id>`
- **AND** the note is still there
