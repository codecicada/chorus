# Design

## Context

`files_write` and `files_create_folder` say "The parent folder must exist." The provider passed the
path straight to `Folder::newFile()` and `Folder::newFolder()`. Measured on 2026-11-29 through the
MCP endpoint, on Nextcloud 34.0.6 and 35.0.3 (`docker compose`, SQLite, admin user), before this
change:

| Call | Nextcloud 34.0.6 | Nextcloud 35.0.3 |
| --- | --- | --- |
| `files_write` `missing/a.md` | tool error `Not permitted: /missing/a.md`; nothing created | same |
| `files_create_folder` `missing/b` | success `{"path": "/missing/b"}`; `missing` created as well | same |
| `files_write` `file.md/a.md` (parent is a file) | tool error `Not permitted: /file.md/a.md` | same |
| `files_create_folder` `file.md/b` (parent is a file) | tool error `Not permitted: /file.md/b` | same |

So the description was false for `files_create_folder`, which silently creates every missing
parent, and `files_write` reported a permission problem the user does not have.

## Decision

1. **Clear error, no parent creation** (decided with the maintainer). Before `newFile()` or
   `newFolder()`, the provider looks up the parent with `Folder::get()`. The tool descriptions stay.
2. **Missing parent:** `Parent folder not found: /<parent>`. It names the folder the model must
   create first, so the model can call `files_create_folder` and retry.
3. **Parent is a file:** `Not a folder: /<parent>`. `files_list` already uses this text when a
   path that must be a folder names a file, so the provider keeps one message for one situation.
4. **A file higher up:** for `file.md/x/y`, Nextcloud reports `file.md/x` as not found. The
   provider then walks up to the nearest existing ancestor and, if it is a file, returns
   `Not a folder: /file.md`, since creating `file.md/x` could never help.
5. The check runs only when something would be created. Replacing an existing file implies its
   parent exists. A path without `/` has the home folder as parent and needs no lookup.
6. **`ADDED` only.** The new requirement states that it comes before the creation the existing
   `files_write` and `files_create_folder` requirements specify, so no existing requirement is
   rewritten and parallel changes to `files-provider` stay independent.

## Consequences

- `files_create_folder` no longer creates parents. A client that relied on it now gets
  `Parent folder not found: /<parent>` and must create each level.
- One extra `Folder::get()` per create; more only when the parent is missing.
- A parent the user may not read keeps the existing mapping: `Not permitted: /<path>`.
- Check and create are two steps. If another request deletes the parent in between,
  `newFolder()` recreates it. The window is short and the result harmless, so it is accepted.
- Smoke checks pin the texts on both supported Nextcloud versions.

## Alternatives

- **Create the parents.** Rejected by the maintainer: it changes what `files_write` does and
  needs new descriptions; a model that mistypes a folder name would scatter new folders.
- **Map Nextcloud's exceptions only.** Rejected: `newFolder()` does not throw, and
  `NotPermittedException` also means a real permission problem.
- **`Not found: /<parent>`** for a missing parent. Rejected: the same text names the target path
  elsewhere, so the model could not tell which path is missing.
