## ADDED Requirements

### Requirement: Writes need an existing parent folder

Before `files_write` creates a file, or `files_create_folder` creates a folder, the provider SHALL check that the parent folder exists; the check comes before the creation those tools specify. A missing parent SHALL give the tool error `Parent folder not found: /<parent>`. A parent, or a folder above it, that is a file SHALL give `Not a folder: /<that file>`. In both cases nothing SHALL be created.

#### Scenario: files_write with a missing parent

- **GIVEN** `missing` does not exist
- **WHEN** a user calls `files_write` with path `missing/a.md` and content `x`
- **THEN** the client gets the tool error `Parent folder not found: /missing`
- **AND** neither `missing` nor `missing/a.md` is created

#### Scenario: files_create_folder with a missing parent

- **GIVEN** `missing` does not exist
- **WHEN** a user calls `files_create_folder` with path `missing/b`
- **THEN** the client gets the tool error `Parent folder not found: /missing`
- **AND** neither `missing` nor `missing/b` is created

#### Scenario: Parent is a file

- **GIVEN** `notes.md` is a file
- **WHEN** a user calls `files_write` with path `notes.md/a.md`, or `files_create_folder` with path `notes.md/b`
- **THEN** the client gets the tool error `Not a folder: /notes.md`

#### Scenario: A file higher up

- **GIVEN** `notes.md` is a file
- **WHEN** a user calls `files_write` with path `notes.md/x/a.md` and content `x`
- **THEN** the client gets the tool error `Not a folder: /notes.md`

#### Scenario: Nested parent exists

- **GIVEN** the folder `Documents/Notes` exists
- **WHEN** a user calls `files_write` with path `Documents/Notes/a.md` and content `x`
- **THEN** `structuredContent` is `{"path": "/Documents/Notes/a.md", "size": 1, "created": true}`
