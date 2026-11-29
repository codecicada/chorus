---
slug: specify-missing-parent-folder
title: Specify writes into a missing folder
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), open items
---

## Why

The descriptions of `files_write` and `files_create_folder` tell the model "The parent folder
must exist." The provider does not check it: it calls `Folder::newFile()` or
`Folder::newFolder()` and maps Nextcloud's exceptions to `Not found: /<path>` or
`Not permitted: /<path>`. What the model sees when the parent is missing depends on Nextcloud,
is untested, and is not in the `files-provider` spec.

## What

- Find out what Nextcloud 34 and 35 do for `files_write` with path `missing/a.md`, and for
  `files_create_folder` with path `missing/b`. Add a smoke check for each.
- Then either return a clear error such as `Parent folder not found: /missing`, or create the
  parents and change the tool descriptions.
- `ADDED` requirement (or scenarios) in `files-provider` for the chosen behaviour.

## Open questions

- Clear error, or create the parents? Creating them makes `files_write` more useful, and it
  changes what the tool does, so it is an OpenSpec change either way.
