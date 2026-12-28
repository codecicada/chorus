# Design

## Context

Seam: `FilesToolProvider::delete()` and `NotesToolProvider::delete()`.

`FileMover::isWithheld()` already tells whether a storage is a share with download disabled. In a received share, `Node::getInternalPath()` is empty for the share itself and holds a path for an item inside it.

## Decision

- Both tools refuse when the storage is a share, `IShare::canDownload()` is false and the internal path is not empty. They check before they call Nextcloud.
- `files_delete` uses `FileMover::isWithheld()`, now public. Notes has its own check, because a provider's code stays in its own folder.

## Consequences

- A user with delete permission on such a share deletes its items in Nextcloud, not through Chorus.
- `files_delete` gives the same answer as `files_move` and `files_copy` for the same item.

## Alternatives

- `canSeeContent()` instead of `canDownload()`: the answer would depend on an admin setting that the move and copy tools ignore.
- Refusing the share itself too: the user could no longer leave a share.
