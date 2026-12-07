## MODIFIED Requirements

### Requirement: files_write creates or replaces a text file

`files_write` SHALL create the file, or replace all content of an existing file, and return `{"path": "/<path>", "size": <bytes>, "created": <bool>}`. A `content` that is not a string SHALL give `content must be a string`. `content` SHALL have `maxLength` 1048576. The top folder SHALL give `path must name a file`. A path that names a folder SHALL give `Not a file: /<path>`.

#### Scenario: Create a file

- **GIVEN** `notes.md` does not exist
- **WHEN** a user calls `files_write` with path `notes.md` and content `hello`
- **THEN** `structuredContent` is `{"path": "/notes.md", "size": 5, "created": true}`

#### Scenario: Replace a file

- **GIVEN** `notes.md` exists
- **WHEN** a user calls `files_write` with path `notes.md` and content `new`
- **THEN** the file's content is `new`
- **AND** `structuredContent.created` is false

#### Scenario: Content is not a string

- **WHEN** a user calls `files_write` with content `["x"]`
- **THEN** the client gets the tool error `content must be a string`

#### Scenario: Content too long

- **WHEN** a user calls `files_write` with path `big.txt` and content of 1048577 characters
- **THEN** the client gets the tool error `content must be at most 1048576 characters long`
- **AND** `big.txt` is not written
