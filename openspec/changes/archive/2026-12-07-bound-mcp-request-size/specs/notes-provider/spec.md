## MODIFIED Requirements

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
