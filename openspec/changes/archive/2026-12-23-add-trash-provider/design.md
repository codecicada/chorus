# Design

## Context

Checked in the images of Nextcloud 34.0.6 and 35.0.3, where the trash code Chorus reaches is the same:

- The trash has no `OCP` API. `OCA\Files_Trashbin\Trash\ITrashManager` is what the web interface
  uses. It merges the trash of every backend (the user's home, and apps such as Team folders).
- `listTrashRoot($user)` returns that user's items, sorted by deletion time, newest first. Each is an
  `ITrashItem`, a `FileInfo` with the file id, `getOriginalLocation()` and `getDeletedTime()`.
- `restoreItem($item)` returns nothing for the default backend: `LegacyTrashBackend` drops the
  `false` of `Trashbin::restore()`. The interface has no way to say where the item went.
- `Trashbin::restore()` uses the top folder when the original folder is gone or not writable. It
  picks a free name, such as `notes (restored).md`, when the name is taken. It throws
  `NotPermittedException` and `NotEnoughSpaceException`.
- A restore is a move, so the item keeps its file id.
- `files_trashbin` is in `defaultEnabled` of `core/shipped.json`.

## Decision

Seam: `lib/Tools/BundledProviders.php`, the list of bundled providers by app id.

1. **A provider of its own under `files_trashbin`**, directly after `files` (scenario "Tool list and
   hints"). The tools disappear when an admin disables the app, and grants are set on it.
2. **`ITrashManager`, named in a comment** ("Deleted file is listed"). Only `listTrashRoot()` and
   `restoreItem()` are called.
3. **The id is the file id, looked up again among the user's own items** ("Only an id from the
   trash"). No path from the client reaches the trash.
4. **The landing path comes from the file id** ("Name taken again", "Original folder gone"). After
   `restoreItem()` the provider finds the id in the user's files. Not finding it is an error, so
   a failure that Nextcloud drops is not reported as a success ("Silent failure"). Finding it after an
   exception is a success, logged as a warning: Nextcloud runs listeners after the move ("An error
   after the move").
5. **`limit` and `name` on the list** ("Limit", "Name filter"). The trash can hold thousands of items.
   Without `name`, an item past the highest limit could not be reached.
6. **`restore` is neither destructive nor open-world**, so it needs `write` ("Tool list and hints").
   It adds a file and replaces nothing, and `files_delete` undoes it.

New pieces: `TrashToolProvider` ("Tool list and hints") and test stubs of the two interfaces. No new
dependency, config key or migration.

## Consequences

- The trash has its own grant. A user kept out of `files` with `none` still sees the names in the
  trash through the fallback `read`, until an admin sets `files_trashbin` too. The CHANGELOG says so.
- A user with `delete` on `files` and only `read` on `files_trashbin` can delete but not restore.
- The whole trash is read for each call, as in the web interface: `ITrashManager` has no paging.
- A Nextcloud release that changes these methods breaks the provider; the smoke test shows it.

## Alternatives

- **The trash over WebDAV.** Rejected: needs the user's credentials and an HTTP request to itself.
- **`ITrashManager::getTrashRootItem()` for the lookup.** Rejected: it takes a trash file name, which
  is a raw trash path.
- **Listen to `NodeRestoredEvent` for the landing path.** Rejected: the default backend dispatches it,
  but other backends need not.
- **Compute the landing path from the original location.** Rejected: it repeats Nextcloud's rules for
  the fallback folder and the free name, and would be wrong when they change.
