---
slug: add-trash-and-versions-providers
title: Restore files from the trash and from old versions
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Clients make mistakes. Undoing a delete or an overwrite today means opening the web interface. Undo
also makes every later write tool safer.

## What

Second of ten planned changes. Needs none of the others.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tools:** `files_trashbin_list`, `files_trashbin_restore`, `files_versions_list`,
`files_versions_restore`.

**Build:** two providers, `lib/Providers/Trash/` and `lib/Providers/Versions/`, registered under app
ids `files_trashbin` and `files_versions`. The tools then disappear when an admin disables the app.
There is no public API, so they call `ITrashManager` and `IVersionManager`, with the comment
AGENTS.md asks for.

**Rules the spec must state:**

- `files_trashbin_restore` needs `write`. It never overwrites: Nextcloud picks a free name.
- `files_versions_restore` needs `delete`, like `files_write`: it replaces a file's content. Nextcloud
  keeps the replaced content as a version, but versions expire.
- Restore takes an id from the list tool and looks it up again. It never accepts a raw trash path.
- Return the path the item really landed at. Nextcloud restores to the top folder when the original
  folder is gone.
- Confirm the restore happened. Nextcloud's default trash backend drops the failure result.

**Not included:** emptying the trash or deleting versions.

**Done when:** a file deleted with `files_delete` and one replaced with `files_write` both come back.

## Open questions

- Should `files_versions_restore` need `delete` or `write`? Recommended: `delete`, because the version
  that undoes it can expire.
