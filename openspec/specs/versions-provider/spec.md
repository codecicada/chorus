# versions-provider Specification

## Purpose

The Versions provider lets MCP clients list the versions Nextcloud keeps of the signed-in user's
files and restore one. Chorus bundles it under the app id `files_versions`.

## Requirements

### Requirement: Two tools with honest hints

The provider SHALL publish `list` readOnly, and `restore` destructive, idempotent and not openWorld. It SHALL publish no tool that deletes a version.

#### Scenario: Tool list and hints

- **WHEN** a user with the Versions app enabled and the grant `delete` on `files_versions` lists tools
- **THEN** the Versions tools are `files_versions_list` and `files_versions_restore`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]` and `restore [false, true]`

#### Scenario: Restore needs delete

- **GIVEN** a user with the grant `write` on `files_versions`
- **WHEN** the user lists tools
- **THEN** `files_versions_restore` is not listed

### Requirement: Paths

Both tools SHALL require `path`, read it relative to the user's home by the Files provider's rules, and refuse `..`, a NUL byte, the top folder, a folder and a missing file.

#### Scenario: Path outside the home folder

- **WHEN** the user calls either tool with `path` `../bob/files/notes.md`
- **THEN** the result is a tool error `path must not contain ".."`

#### Scenario: Folder

- **WHEN** the user calls either tool with the path of the folder `Documents`
- **THEN** the result is a tool error `Not a file: /Documents`

### Requirement: List versions

`files_versions_list` SHALL return the file's versions, newest first, as `{revision, current, modified, size, mimetype, author, label}`, never their content. `revision` is text, `current` is true for the file as it is now, `modified` is ISO 8601 in the user's time zone, and `author` and `label` are `null` when Nextcloud has none. `author` and `label` SHALL be marked untrusted.

#### Scenario: List the versions of a replaced file

- **GIVEN** a file whose content `files_write` replaced
- **WHEN** the user calls `files_versions_list` with its path
- **THEN** `structuredContent.items` holds the current version with `current` true, then the replaced one with `current` false
- **AND** no item holds content

### Requirement: Restore a version

`files_versions_restore` SHALL require `path` and `revision`, look `revision` up among the versions of that file, restore it, and return `{path, revision, replacedRevision}`. `replacedRevision` SHALL be the revision that holds the replaced content, or `null` when none was found; a failed search SHALL NOT turn a restore into an error. The tool description SHALL say that Nextcloud keeps the replaced content as a version and that versions expire.

#### Scenario: Restore a version

- **GIVEN** a file with the text `first`, replaced by `second`
- **WHEN** the user restores the revision that holds `first`
- **THEN** the file's text is `first`
- **AND** restoring `replacedRevision` brings `second` back

#### Scenario: Replaced content not kept

- **GIVEN** Nextcloud kept no version of the replaced content
- **WHEN** a restore succeeds
- **THEN** `replacedRevision` is `null`

#### Scenario: Unknown revision

- **WHEN** the user restores a `revision` that is not among the file's versions
- **THEN** the result is a tool error `Not found: revision <revision> of /<path>`
- **AND** the file is unchanged

#### Scenario: Current version

- **WHEN** the user restores the revision the file has now
- **THEN** the result is a tool error `Already the current version: <revision> of /<path>`

### Requirement: Failed restores are tool errors

`files_versions_restore` SHALL confirm that Nextcloud restored the version, and return a tool error when it did not, when the user may not update the file, or when the file is locked.

#### Scenario: Read-only share

- **GIVEN** a file shared with the user with only the `read` permission
- **WHEN** the user restores one of its versions
- **THEN** the result is a tool error that starts with `Not permitted: /<path>`
- **AND** the file is unchanged

#### Scenario: Rollback fails

- **GIVEN** Nextcloud reports that the rollback failed, or reports nothing and the file's ETag is unchanged
- **WHEN** the user restores a version
- **THEN** the result is a tool error `Not restored: Nextcloud could not restore revision <revision> of /<path>`

#### Scenario: Locked file

- **GIVEN** a locked file
- **WHEN** the user restores one of its versions
- **THEN** the result is a tool error `File is locked: /<path>`
