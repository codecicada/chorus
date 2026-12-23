---
slug: add-files-move-copy
title: Move and copy files
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Clients can list, read, write, search and delete files, but not move them. Today a client has to
rewrite a text file elsewhere and delete the original, and cannot relocate a PDF or an image at all.

## What

First of ten planned changes. Needs none of the others.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tools:** `files_move` and `files_copy`, each with `from` and `to`. `to` is the full new path, so
a rename is a move within the same folder.

**Build:** in `lib/Providers/Files/FilesToolProvider.php`, using `OCP\Files\Node::move()` and
`copy()`. Reuse `path()` and `checkParentFolder()`.

**Rules the spec must state:**

- Refuse an existing target. Nextcloud's own rename does not refuse it.
- Refuse the top folder as source, and a folder moved or copied into itself. Nextcloud throws
  `ForbiddenException` for the move, which the provider does not catch today.
- Refuse a source whose content a share withholds. Nextcloud checks this for COPY and MOVE in
  WebDAV only (`ViewOnlyPlugin`), so without our own check a copy would leak a view-only file.
  For a folder, check every share mounted at or below it.

**Done when:** a PDF moves intact, a view-only file cannot be copied, and no call overwrites a file.

## Open questions

- Which grant level? Recommended: `delete`. The target can be a shared folder, which hands data to
  other people, and the security model calls that destructive. `files_write` already needs `delete`.
