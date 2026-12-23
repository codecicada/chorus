# Proposal

- One read-only tool, `chorus_search`, looks for a text in every app at once.
- It searches only the apps the user has enabled and holds at least `read` on.
- Hits are grouped by app and carry the ids other Chorus tools take.

## Why

Finding everything about one subject takes a call per app, and some apps have no search tool.

## What Changes

- A bundled provider in `lib/Providers/Search/`, under Chorus's own app id, on Nextcloud's unified
  search.
- Unit tests, stubs, smoke, docs.

## Non-goals

- No search of users, settings, the app store, teams, file comments or services outside Nextcloud.
- No full-text search of files: Nextcloud's file search matches names.
- No filters (date, person) and no paging.

## Capabilities

### New Capabilities

- `search-provider`: the unified search tool.

### Modified Capabilities

None.

## Impact

`lib/Providers/Search/`, `lib/Tools/BundledProviders.php`, `tests/stubs/OC/Search/`, smoke, docs.
