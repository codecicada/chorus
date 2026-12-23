# Proposal

- Two tools under the app id `files_versions`: `files_versions_list` and `files_versions_restore`.
- A client can undo an overwrite, such as a `files_write`, without the web interface.
- Restoring replaces content, so it needs the `delete` grant, like `files_write`.

## Why

Clients make mistakes. Undoing an overwrite today means opening the web interface.

## What Changes

- A bundled provider in `lib/Providers/Versions/`, stubs, unit tests, smoke.

## Non-goals

- No tool deletes, labels or reads the content of a version.
- No trash tools: a separate change adds them.
- No change to the Files provider.

## Capabilities

### New Capabilities

- `versions-provider`: list and restore the versions of a file.

### Modified Capabilities

None.

## Impact

`lib/Providers/Versions/`, one line in `lib/Tools/BundledProviders.php`, smoke, docs, store
description.
