# Spec Delta

## MODIFIED Requirements

### Requirement: Five tools with honest hints

The provider SHALL publish five file tools with these hints: `files_list` and `files_read` readOnly; `files_write` destructive and idempotent; `files_create_folder` no hint; `files_delete` destructive and idempotent. Each of these five SHALL require a string argument `path`. `files_write` SHALL also require a string argument `content`.

#### Scenario: Tool list and hints

- **WHEN** a user lists tools
- **THEN** the Files file tools are `files_list`, `files_read`, `files_write`, `files_create_folder` and `files_delete`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]`, `read [true, false]`, `write [false, true]`, `create_folder [false, false]`, `delete [false, true]`

## ADDED Requirements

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
