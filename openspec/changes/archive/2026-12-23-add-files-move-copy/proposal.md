# Proposal

- Two Files tools: `files_move` (also renames) and `files_copy`, for files and folders of any type.
- They never replace an existing file.
- They refuse a source that a share gives without download, as Nextcloud does in WebDAV.

## Why

A client can only rewrite a text file elsewhere and delete the original. It cannot relocate a PDF
or an image at all.

## What Changes

- Two tools in `lib/Providers/Files/`, unit tests, smoke.

## Non-goals

- No overwrite option and no creation of missing parent folders.
- No change to the other Files tools.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `files-provider`: the move and copy tools.

## Impact

`lib/Providers/Files/`, smoke, README tools table, CHANGELOG.
