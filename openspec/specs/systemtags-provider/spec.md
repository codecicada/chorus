# systemtags-provider Specification

## Purpose

The tags provider lets MCP clients use Nextcloud's collaborative tags on the signed-in user's
files. Chorus bundles it under the app id `systemtags`, so its tools are `systemtags_<name>`.

## Requirements

### Requirement: Three tools with honest hints

The provider SHALL publish `list_tags` readOnly, `tag` with no hint, and `untag` idempotent.

#### Scenario: Tool list and hints

- **WHEN** a user with the systemtags app enabled lists tools
- **THEN** the tags tools are `systemtags_list_tags`, `systemtags_tag` and `systemtags_untag`
- **AND** their `[readOnly, destructive]` hints are `list_tags [true, false]`, `tag [false, false]`, `untag [false, false]`

### Requirement: List tags

`systemtags_list_tags` SHALL return the tags the user may see as `{id, name, assignable}`, where `assignable` says whether the user may tag files with it. With `path` it SHALL return the visible tags of that file or folder.

#### Scenario: Tags of a file

- **GIVEN** a file tagged `Invoice`
- **WHEN** a user calls `systemtags_list_tags` with its path
- **THEN** `structuredContent.items` holds `Invoice`

### Requirement: Tag and untag

`systemtags_tag` SHALL require `path` and `tag` (a tag name) and add the tag to that file or folder; with `create` `true` it SHALL first create a missing tag, visible and assignable, when Nextcloud lets the user create tags. `systemtags_untag` SHALL require `path` and `tag` and remove the tag. Both SHALL return the file's visible tags.

#### Scenario: Tag a file

- **GIVEN** a tag `Invoice`
- **WHEN** a user calls `systemtags_tag` with a file's path and tag `Invoice`
- **THEN** the result's tags include `Invoice`
- **AND** `files_search` with tag `Invoice` finds the file

#### Scenario: Missing tag without create

- **WHEN** a user calls `systemtags_tag` with tag `NoSuchTag`
- **THEN** the client gets the tool error `Not found: tag NoSuchTag`

### Requirement: Nextcloud's tag permissions apply

A tag the user may not see SHALL give `Not found: tag <name>`, one the user may not assign `Not permitted: tag <name>`, and a file the user may not change `Not permitted: /<path>`, as Nextcloud's own tag interface decides.

#### Scenario: Read-only file

- **GIVEN** a file shared with the user without the update permission
- **WHEN** the user calls `systemtags_tag` on it
- **THEN** the client gets the tool error `Not permitted: /<path>`
