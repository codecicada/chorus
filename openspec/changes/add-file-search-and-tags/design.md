# Design

## ADR 1: Search in the Files provider, tags in their own

**Context.** Searching reads the user's files, which `files` grants already cover. Tags belong
to the `systemtags` app, which ships with Nextcloud, and change what other users see on a file.

**Decision.** `files_search` joins `lib/Providers/Files/` under `files`. Tags get
`lib/Providers/SystemTags/` under the app id `systemtags`, so their tools are `systemtags_<name>`
and their grants are separate (scenarios "Search tool listed", "Tool list and hints").

**Consequences.** `read` on `files` can search; tagging needs `write` on `systemtags`. The Files
tool-list requirement now names the file tools, and `path` is optional for `files_search` only.

**Alternatives.** Tags under `files`: one grant would cover writing files and labelling them for
everyone.

## ADR 2: A real search query through the public interfaces

**Context.** `Folder::search(string)` matches names with no limit, and `searchByMime()` and
`searchByTag()` cannot be combined. `Folder::search(ISearchQuery)` runs one database query with
an operation tree, an order and a limit; core's own `SearchQuery`, `SearchComparison`,
`SearchBinaryOperator` and `SearchOrder` are private. Core reads a query only through
`OCP\Files\Search\ISearchQuery`, `ISearchComparison`, `ISearchBinaryOperator` and `ISearchOrder`
(the same on Nextcloud 34 and 35); its optimizers skip operators that are not its own class.

**Decision.** `lib/Providers/Files/Search/` holds four small classes implementing those public
interfaces, each with a `__toString()` in core's format, which core's optimizer uses as a key (a
probe on Nextcloud 35 failed without it). `files_search` builds an `AND` of `name` `like` (with
`%` and `_` escaped), `mimetype` `eq` or `like <group>/%`, `mtime` `gte` (after) and `lt`
(before), and `systemtag` `eq`, ordered by `mtime`
descending, with the limit, for the signed-in user, on the folder at `path` (scenarios "By name
and type", "By tag", "Newest first and limited").

**Consequences.** One query, limited in the database, as WebDAV SEARCH does. A method added to
these interfaces in a later Nextcloud would break the classes; CI on 35 shows it.

**Alternatives.** String search and filtering in PHP: loads every name match into memory.

## ADR 3: Tags through the public tag manager

**Context.** `OCP\SystemTag\ISystemTagManager` and `ISystemTagObjectMapper` list, find, create
and assign tags, with `canUserSeeTag()`, `canUserAssignTag()` and `canUserCreateTag()`. The WebDAV
tag interface also requires update permission on the file to tag or untag it.

**Decision.** The provider lists the tags the user may see; `tag` and `untag` find the tag by name
among those, check `canUserAssignTag()` and the file's update permission, and assign or unassign
by file id (`files`). `create` makes a missing tag visible and assignable only when
`canUserCreateTag()` allows (scenarios "Tag a file", "Missing tag without create", "Read-only
file").

**Consequences.** Tags are shared by every user; a created tag is visible to all.

## ADR 4: Hints

**Decision.** `files_search` and `list_tags` readOnly; `tag` no hint (it adds, and may create a
tag); `untag` idempotent and not destructive (a label goes, the file stays).

**Consequences.** `write` on `systemtags` can tag and untag.
