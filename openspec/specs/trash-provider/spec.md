# trash-provider Specification

## Purpose

The Trash provider lets MCP clients list the signed-in user's deleted files and restore them. Chorus
bundles it under the app id `files_trashbin`.

## Requirements

### Requirement: Two tools with honest hints

The provider SHALL publish `list` readOnly, and `restore` neither readOnly, destructive, idempotent nor openWorld, so that `restore` needs the `write` grant. It SHALL publish no tool that empties the trash or deletes from it.

#### Scenario: Tool list and hints

- **WHEN** a user with the Deleted files app enabled and the `write` grant on `files_trashbin` lists tools
- **THEN** the trash tools are `files_trashbin_list` and `files_trashbin_restore`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]`, `restore [false, false]`

#### Scenario: A read grant does not restore

- **GIVEN** a user with the `read` grant on `files_trashbin`
- **WHEN** the user calls `files_trashbin_restore`
- **THEN** the call is refused as an unknown tool

### Requirement: List the trash

`files_trashbin_list` SHALL return the items at the top of the user's own trash, last deleted first, as `{id, name, type, size, mimetype, originalPath, deletedAt}`, where `type` is `file` or `folder`, `originalPath` is the path the item was deleted from and `deletedAt` is ISO 8601 in the user's time zone. It SHALL take `name`, which keeps items whose name contains it, ignoring case, and `limit`, from 1 to 200, default 50. `name` and `originalPath` SHALL be marked untrusted.

#### Scenario: Deleted file is listed

- **GIVEN** the user deleted `Documents/notes.md`
- **WHEN** the user calls `files_trashbin_list`
- **THEN** `structuredContent.items` holds an item with `name` `notes.md`, `type` `file` and `originalPath` `/Documents/notes.md`

#### Scenario: Limit

- **GIVEN** 60 items in the trash
- **WHEN** the user calls `files_trashbin_list` without `limit`
- **THEN** the result holds the 50 items deleted last

#### Scenario: Name filter

- **GIVEN** `photo.jpg` and `Notes.md` in the trash
- **WHEN** the user calls `files_trashbin_list` with `name` `notes`
- **THEN** the result holds only `Notes.md`

### Requirement: Restore by id

`files_trashbin_restore` SHALL require `id`, the integer id of an item from `files_trashbin_list`, and look it up again among the user's own trash items. It SHALL NOT accept a path in the trash. An id that is not there SHALL give `Not found in the trash: <id>` and change nothing.

#### Scenario: Only an id from the trash

- **GIVEN** a file of the user that is not in the trash
- **WHEN** the user calls `files_trashbin_restore` with that file's id
- **THEN** the client gets the tool error `Not found in the trash: <id>`

#### Scenario: Trash path refused

- **WHEN** the user calls `files_trashbin_restore` with `id` `"/notes.md.d1700000000"`
- **THEN** the client gets the tool error `id must be an integer`

### Requirement: A restore never overwrites and says where the item landed

`files_trashbin_restore` SHALL leave existing files unchanged and return `{id, path, originalPath}`, where `path` is the item's real path after the restore. `path` and `originalPath` SHALL be marked untrusted.

#### Scenario: Restore a deleted file

- **GIVEN** the user deleted `Documents/notes.md`
- **WHEN** the user calls `files_trashbin_restore` with its id
- **THEN** the result has `path` `/Documents/notes.md`, and the file has its content back

#### Scenario: Name taken again

- **GIVEN** the user deleted `Documents/notes.md` and then created another `Documents/notes.md`
- **WHEN** the user restores the deleted one
- **THEN** the new file keeps its content
- **AND** `path` is another name in `/Documents` that holds the restored content

#### Scenario: Original folder gone

- **GIVEN** the user deleted `Documents/notes.md` and then the folder `Documents`
- **WHEN** the user restores `notes.md`
- **THEN** the result has `path` `/notes.md` and `originalPath` `/Documents/notes.md`

### Requirement: A restore is confirmed

After asking Nextcloud to restore, `files_trashbin_restore` SHALL check that the item is in the user's files, and report success only then. An item still in the trash SHALL give `Not restored: <id> is still in the trash`. An item in neither place SHALL give `<id> left the trash, but was not found in the user's files`. A refusal by Nextcloud SHALL give `Not permitted: restore <id>` or `Not enough free space to restore <id>`.

#### Scenario: An error after the move

- **GIVEN** a restore that moves the item back, after which another app's listener throws
- **WHEN** the user calls `files_trashbin_restore` with its id
- **THEN** the result has the `path` where the item landed, and the error goes to the Nextcloud log

#### Scenario: Silent failure

- **GIVEN** a trash item whose restore fails without an exception
- **WHEN** the user calls `files_trashbin_restore` with its id
- **THEN** the client gets the tool error `Not restored: <id> is still in the trash`
