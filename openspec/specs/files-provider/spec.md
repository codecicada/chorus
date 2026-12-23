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

### Requirement: Move and copy tools

The provider SHALL also publish `files_move` and `files_copy`, both destructive, not idempotent and closed-world. Each SHALL require the string arguments `from` and `to`. `to` is the full new path. The path rules of this spec apply to both, with the argument's name in the error, and a backslash SHALL count as `/`.

#### Scenario: Tool list and hints for move and copy

- **WHEN** a user with the `delete` grant lists tools
- **THEN** the list also holds `files_move` and `files_copy`, each with `readOnlyHint` false, `destructiveHint` true, `idempotentHint` false and `openWorldHint` false

#### Scenario: Path leaves the home folder

- **WHEN** a user calls `files_move` with from `a.md` and to `../bob/a.md` or `..\bob\a.md`
- **THEN** the client gets the tool error `to must not contain ".."`

### Requirement: Moving and copying keep the content

`files_move` SHALL move, and `files_copy` SHALL copy, the file or folder at `from` to `to`, whatever its type, and return `{"from": "/<from>", "to": "/<to>"}`.

#### Scenario: Move a PDF

- **GIVEN** the file `a.pdf` and the folder `Archive`
- **WHEN** a user calls `files_move` with from `a.pdf` and to `Archive/b.pdf`
- **THEN** `structuredContent` is `{"from": "/a.pdf", "to": "/Archive/b.pdf"}`
- **AND** `Archive/b.pdf` has the bytes `a.pdf` had, and `a.pdf` is gone

#### Scenario: Rename a file

- **WHEN** a user calls `files_move` with from `a.md` and to `b.md`
- **THEN** the file is named `b.md` in the same folder

#### Scenario: Copy a folder

- **GIVEN** the folder `Projects` holds `a.pdf`
- **WHEN** a user calls `files_copy` with from `Projects` and to `Projects 2`
- **THEN** `Projects/a.pdf` and `Projects 2/a.pdf` both exist with the same bytes

### Requirement: Moving and copying never replace anything

A `to` that exists SHALL give the tool error `Already exists: /<to>`. A missing `from` SHALL give `Not found: /<from>`. A missing parent of `to`, or one that is a file, SHALL give the errors of "Writes need an existing parent folder". In each case nothing SHALL change.

#### Scenario: Target exists

- **GIVEN** the files `a.md` and `b.md`
- **WHEN** a user calls `files_move` or `files_copy` with from `a.md` and to `b.md`
- **THEN** the client gets the tool error `Already exists: /b.md`
- **AND** both files keep their content

#### Scenario: Parent of the target is missing

- **WHEN** a user calls `files_copy` with from `a.md` and to `missing/a.md`, and `missing` does not exist
- **THEN** the client gets the tool error `Parent folder not found: /missing`

### Requirement: The top folder and a folder into itself are refused

The top folder as `from` SHALL give `Refusing to move the top folder` or `Refusing to copy the top folder`, and as `to` SHALL give `to must name a file or folder`. A folder moved or copied into itself, or into a folder it holds, SHALL give `Cannot move a folder into itself: /<from>` or `Cannot copy a folder into itself: /<from>`, also when `to` reaches that folder through another share.

#### Scenario: Top folder

- **WHEN** a user calls `files_copy` with from `/` and to `Backup`
- **THEN** the client gets the tool error `Refusing to copy the top folder`

#### Scenario: Folder into itself

- **WHEN** a user calls `files_copy` with from `Projects` and to `Projects/copy`
- **THEN** the client gets the tool error `Cannot copy a folder into itself: /Projects`
- **AND** nothing is created

#### Scenario: Into itself through another share

- **GIVEN** the user received the folder `Outer` and, as a separate share, the folder `Inner` that lies in it
- **WHEN** the user calls `files_copy` with from `Outer` and to `Inner/copy`
- **THEN** the client gets the tool error `Cannot copy a folder into itself: /Outer`

### Requirement: Copies are complete

`files_copy` of a folder with a share or other storage mounted below it SHALL give `Cannot copy a folder that holds a share or other storage: /<mount>`. A copy that fails after it created `to` SHALL give `The copy failed and is incomplete: /<to>`.

#### Scenario: Copy a folder that holds a share

- **GIVEN** the user's own folder `Own` holds the received folder `Own/Nested`, shared with download enabled
- **WHEN** the user calls `files_copy` with from `Own` and to `Backup`
- **THEN** the client gets the tool error `Cannot copy a folder that holds a share or other storage: /Own/Nested`
- **AND** `files_move` with the same arguments moves `Own` with the share in it

#### Scenario: Copy fails midway

- **GIVEN** Nextcloud fails to copy a file of the folder `Projects` after it copied others
- **WHEN** a user calls `files_copy` with from `Projects` and to `Projects 2`
- **THEN** the client gets the tool error `The copy failed and is incomplete: /Projects 2`

### Requirement: Refusals by Nextcloud are tool errors

A target folder without create permission, a name Nextcloud forbids and any other refusal by Nextcloud SHALL give `Not permitted: /<from> to /<to>`. A locked file SHALL give `Locked, try again later: /<from> to /<to>`.

#### Scenario: Read-only target folder

- **GIVEN** the folder `Shared` is shared with the user read-only
- **WHEN** the user calls `files_move` with from `a.md` and to `Shared/a.md`
- **THEN** the client gets the tool error `Not permitted: /a.md to /Shared/a.md`
- **AND** `a.md` stays where it is

#### Scenario: Forbidden name

- **WHEN** a user calls `files_move` or `files_copy` with from `a.md` and to `.htaccess`
- **THEN** the client gets the tool error `Not permitted: /a.md to /.htaccess`

### Requirement: Shares without download are not moved or copied

`files_move` and `files_copy` SHALL refuse a source that lies in a share with download disabled, and a folder with such a share mounted anywhere below it, with the tool error `Not permitted: /<path>`, where `<path>` is the source or the share below it. This SHALL NOT depend on `shareapi_allow_view_without_download`.

#### Scenario: View-only file

- **GIVEN** the file `secret.pdf` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `files_copy` with from `secret.pdf` and to `mine.pdf`
- **THEN** the client gets the tool error `Not permitted: /secret.pdf`
- **AND** `mine.pdf` is not created

#### Scenario: Viewing allowed without download

- **GIVEN** the same share, and `shareapi_allow_view_without_download` is on
- **WHEN** the user calls `files_copy` with from `secret.pdf` and to `mine.pdf`
- **THEN** the client gets the tool error `Not permitted: /secret.pdf`

#### Scenario: Folder that holds a share without download

- **GIVEN** the user's own folder `Own` holds the received folder `Own/Nested`, shared with download disabled
- **WHEN** the user calls `files_move` or `files_copy` with from `Own` and to `Mine`
- **THEN** the client gets the tool error `Not permitted: /Own/Nested`
- **AND** `Mine` is not created
