# files-provider Delta

## ADDED Requirements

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
