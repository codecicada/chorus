# files-provider Specification

## Purpose

The Files provider lets MCP clients list, read, write, create and delete in the signed-in user's
files. Chorus bundles it under the app id `files`, and it is the reference provider for authors.

## Requirements

### Requirement: Five tools with honest hints

The provider SHALL publish five file tools with these hints: `files_list` and `files_read` readOnly; `files_write` destructive and idempotent; `files_create_folder` no hint; `files_delete` destructive and idempotent. Each of these five SHALL require a string argument `path`. `files_write` SHALL also require a string argument `content`.

#### Scenario: Tool list and hints

- **WHEN** a user lists tools
- **THEN** the Files file tools are `files_list`, `files_read`, `files_write`, `files_create_folder` and `files_delete`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]`, `read [true, false]`, `write [false, true]`, `create_folder [false, false]`, `delete [false, true]`

### Requirement: Paths are relative to the user's home folder

Every tool SHALL act in the calling user's home folder. The provider SHALL split `path` on `/` and drop empty and `.` segments. `/`, `.` and the empty string SHALL name the top folder. Results and error messages SHALL show the normalized path with a leading `/`.

#### Scenario: Extra slashes and dots

- **WHEN** a user calls `files_read` with path `//Documents/./a.md/`
- **THEN** the provider reads `Documents/a.md` in the user's home folder

### Requirement: Paths cannot leave the home folder

The provider SHALL refuse a path that has a `..` segment with the tool error `path must not contain ".."`, before it touches any file.

#### Scenario: Parent segment

- **WHEN** a user calls `files_read` with path `../bob/secret.txt`, `Documents/../../bob` or `/..`
- **THEN** the client gets the tool error `path must not contain ".."`
- **AND** no file is accessed

### Requirement: Path must be a string

The provider SHALL refuse a `path` that is not a string with the tool error `path must be a string`, and a `path` that contains a NUL byte with the tool error `path must not contain a NUL byte`.

#### Scenario: Path is a number

- **WHEN** a user calls `files_list` with path `3`
- **THEN** the client gets the tool error `path must be a string`

#### Scenario: Path contains a NUL byte

- **WHEN** a user calls `files_read` with path `a\u0000b`
- **THEN** the client gets the tool error `path must not contain a NUL byte`
- **AND** no file is accessed

### Requirement: files_list

`files_list` SHALL return `{"path": "/<path>", "items": [...]}`. Each item SHALL hold `name`, `type` (`folder` or `file`), `size`, `mimetype` and `modified` (ISO 8601). A path that names a file SHALL give the tool error `Not a folder: /<path>`.

#### Scenario: List a folder

- **GIVEN** the folder `Documents` holds the file `a.md`
- **WHEN** a user calls `files_list` with path `Documents`
- **THEN** `structuredContent.path` is `/Documents`
- **AND** `structuredContent.items` holds one item with `name` `a.md` and `type` `file`

#### Scenario: List a file

- **WHEN** a user calls `files_list` with the path of a file `a.md`
- **THEN** the client gets the tool error `Not a folder: /a.md`

### Requirement: files_read reads UTF-8 text of at most 1 MiB

`files_read` SHALL return the file's content as text. A file larger than 1048576 bytes SHALL give the tool error `The file has <size> bytes. This tool reads at most 1048576 bytes.` without reading the content. Content that is not valid UTF-8 SHALL give `Not a UTF-8 text file: /<path>`. A folder SHALL give `Not a file: /<path>`.

#### Scenario: Read a text file

- **GIVEN** the file `a.md` contains `hi`
- **WHEN** a user calls `files_read` with path `a.md`
- **THEN** the client gets the text `hi`

#### Scenario: File too large

- **GIVEN** the file `big.bin` has 1048577 bytes
- **WHEN** a user calls `files_read` with path `big.bin`
- **THEN** the client gets the tool error `The file has 1048577 bytes. This tool reads at most 1048576 bytes.`
- **AND** the content is not read

#### Scenario: Binary content

- **GIVEN** the file `a.bin` contains the bytes `FF FE`
- **WHEN** a user calls `files_read` with path `a.bin`
- **THEN** the client gets the tool error `Not a UTF-8 text file: /a.bin`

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

### Requirement: files_create_folder

`files_create_folder` SHALL create the folder and return `{"path": "/<path>"}`. A path that already exists SHALL give `Already exists: /<path>`. The top folder SHALL give `path must name a folder`.

#### Scenario: Create a folder

- **GIVEN** `Projects` does not exist
- **WHEN** a user calls `files_create_folder` with path `Projects`
- **THEN** `structuredContent` is `{"path": "/Projects"}`

#### Scenario: Folder exists

- **GIVEN** `Projects` exists
- **WHEN** a user calls `files_create_folder` with path `Projects`
- **THEN** the client gets the tool error `Already exists: /Projects`

### Requirement: files_delete never deletes the top folder

`files_delete` SHALL delete the file or folder and return `{"deleted": "/<path>"}`. The top folder SHALL give the tool error `Refusing to delete the top folder`, and nothing SHALL be deleted.

#### Scenario: Delete a file

- **WHEN** a user calls `files_delete` with the path of an existing file `old.txt`
- **THEN** `structuredContent` is `{"deleted": "/old.txt"}`
- **AND** a later `files_read` of `old.txt` gives a tool error

#### Scenario: Delete the top folder

- **WHEN** a user calls `files_delete` with path `/`
- **THEN** the client gets the tool error `Refusing to delete the top folder`

### Requirement: Missing and forbidden paths are tool errors

A path that does not exist SHALL give the tool error `Not found: /<path>`. A path the user may not access or change SHALL give `Not permitted: /<path>`. `files_read` of a file in a share whose content the user may not see SHALL give `Not permitted: /<path>`.

#### Scenario: Path does not exist

- **WHEN** a user calls `files_delete` with path `gone.txt` and the file does not exist
- **THEN** the client gets the tool error `Not found: /gone.txt`

#### Scenario: File in a share whose content the user may not see

- **GIVEN** the file `Shared/secret.md` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `files_read` with path `Shared/secret.md`
- **THEN** the client gets the tool error `Not permitted: /Shared/secret.md` and no content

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

### Requirement: Search tool

The provider SHALL also publish `search`, readOnly.

#### Scenario: Search tool listed

- **WHEN** a user lists tools
- **THEN** the list also holds `files_search` with hints `[true, false]`

### Requirement: Search criteria

`files_search` SHALL take `name` (part of a file or folder name, any case), `mimetype` (a full type such as `application/pdf`, or a group such as `image`), `modifiedAfter` and `modifiedBefore` (ISO 8601 date or date-time, read in the user's time zone), `tag` (a tag name), `path` (a folder to search in, by default the whole home folder) and `limit` (1 to 200, default 50). It SHALL match the files that meet all the given criteria.

#### Scenario: By name and type

- **GIVEN** the files `Report 2026.pdf`, `Report.odt` and `notes.md`
- **WHEN** a user calls `files_search` with name `report` and mimetype `application/pdf`
- **THEN** `structuredContent.items` holds `Report 2026.pdf` only

#### Scenario: By tag

- **GIVEN** a file tagged `Invoice`
- **WHEN** a user calls `files_search` with tag `Invoice`
- **THEN** `structuredContent.items` holds that file

### Requirement: At least one criterion

`files_search` SHALL require at least one of `name`, `mimetype`, `modifiedAfter`, `modifiedBefore` and `tag`, else give `Give at least one of name, mimetype, modifiedAfter, modifiedBefore or tag`.

#### Scenario: No criterion

- **WHEN** a user calls `files_search` with only `path` `Documents`
- **THEN** the client gets that tool error

### Requirement: Search results

`files_search` SHALL return up to `limit` items, most recently modified first, each as `{path, name, type, size, mimetype, modified}`, with `path` relative to the user's home folder, `type` `file` or `folder` and `modified` ISO 8601 in the user's time zone. `%` and `_` in `name` SHALL match themselves.

#### Scenario: Newest first and limited

- **GIVEN** three matching files modified on three different days
- **WHEN** a user calls `files_search` with `limit` `2`
- **THEN** `structuredContent.items` holds the two most recent, newest first
