# Design

## Context

`OCP\Files\Node::move()` and `copy()` do the work, on Nextcloud 34 and 35 alike, but leave gaps:

- Both replace an existing target.
- `move()` throws `OCP\Files\ForbiddenException` for a folder moved into itself, and for a mount,
  such as a received share, that cannot go to the target. The provider does not catch it.
- `copy()` has no guard for a folder copied into itself.
- `move()` skips the create permission when the target folder is the top of a received share, so it
  would write into a read-only share. WebDAV checks it (`Sabre\Directory::moveInto`).
- `copy()` leaves out shares and storages mounted below the folder, does not check the new name,
  and leaves a part behind when it fails midway, all without saying so.
- Neither looks at a share's download permission. Only WebDAV does (`OCA\DAV\DAV\ViewOnlyPlugin`),
  with `IShare::canDownload()` for COPY and MOVE.
- Both read a backslash in a path as a slash.

## Decision

Seam: `FilesToolProvider` in `lib/Providers/Files/`.

1. **Two tools with `from` and `to`**, `to` being the full new path, so a rename is a move
   ("Rename a file").
2. **Both are destructive and not idempotent**, so they need the `delete` grant. The target can be
   a shared folder, which hands the data to other people ("Tool list and hints for move and copy").
3. **Refuse an existing target** ("Target exists").
4. **Compare file ids as well as paths** ("Into itself through another share"). Two received shares
   can be a folder and a folder inside it, mounted side by side. Copying the outer one into the
   inner one would not end.
5. **Ask `canDownload()`, not `canSeeContent()`** ("Viewing allowed without download"). With
   `shareapi_allow_view_without_download` on, its default, a user may view such a file but WebDAV
   still refuses to copy it.
6. **Check the source and every mount below it** through `IRootFolder::getMountsIn()`, and name the
   share that withholds its content ("Folder that holds a share without download").
7. **Ask for create permission on the target folder** ("Read-only target folder") when the folder
   changes. A rename needs update permission, which Nextcloud checks.
8. **Refuse to copy a folder with mounts below it** ("Copy a folder that holds a share"). A copy
   that silently lacks files loses data once the client deletes the original.
9. **Name an incomplete copy** ("Copy fails midway") rather than delete it: a tool that never
   replaces anything should not delete on its own either.

New module: `FileMover`, for the scenarios named above. No new dependency.

## Consequences

- Clients can sort files of any type.
- A folder that holds a share can be moved but not copied; a client copies its parts instead.
- A share without download cannot be renamed or moved with these tools, not even within itself,
  where WebDAV allows it.

## Alternatives

- **The `write` grant**, as for other moves. Rejected: see decision 2.
- **WebDAV's exception for a target in the same share.** Rejected: it is one more path to get
  wrong, for little use.
- **An `overwrite` argument.** Rejected: `files_delete` followed by a move says the same openly.
