# Proposal

- `files_search` in the Files provider: find the user's files by name, type, modification date
  and tag, newest first, in one database query with a limit, as WebDAV SEARCH does.
- A bundled tags provider under the app id `systemtags`: list collaborative tags, tag and untag
  a file, with Nextcloud's own tag permissions.
- Only public `OCP` APIs; the search query uses Chorus's own implementations of the public
  search interfaces.

## Why

Clients could reach a file only by walking folders, and could not label files.

## What Changes

- `files_search` in `lib/Providers/Files/`; `lib/Providers/SystemTags/`, three tools; smoke.

## Non-goals

- No full-text search of file contents, no renaming or deleting tags, no tag colours or groups.

## Capabilities

### New Capabilities

- `systemtags-provider`: the three tag tools.

### Modified Capabilities

- `files-provider`: `files_search`; the tool-list requirement names the file tools and no longer
  says every tool takes `path`.

## Impact

`lib/Providers/Files/`, new `lib/Providers/SystemTags/`, one line in `BundledProviders`, smoke,
docs. No stubs and no app to install: `systemtags` ships with Nextcloud.
