# Proposal

- `files_write` and `files_create_folder` check that the parent folder exists before they create.
- A missing parent gives `Parent folder not found: /<parent>`; a parent that is a file gives
  `Not a folder: /<parent>`.
- No parent folders are created; the tool descriptions stay as they are.

## Why

Both descriptions say "The parent folder must exist." The provider does not check it, so the
model gets whatever Nextcloud throws, which is untested and not in the spec.

## What Changes

- Parent check in `FilesToolProvider::write()` and `createFolder()`, with unit tests.
- Two smoke checks with a missing parent.
- `ADDED` requirement in `files-provider`.

## Non-goals

- Creating missing parent folders.
- Changing other error texts or the tool descriptions.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `files-provider`: writes need an existing parent folder.

## Impact

`lib/Providers/Files/FilesToolProvider.php`, its test, `scripts/smoke.sh`.
