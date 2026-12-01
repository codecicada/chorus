# Design

## ADR 1: Where the provider plugs in

**Context.** Bundled providers register in `RegisterBundledProviders::BUNDLED`. Chorus checks
that the user has the app enabled before it builds the provider.

**Decision.** A bundled provider in `lib/Providers/Notes/` under the app id `notes`. Tools are
published as `notes_<name>`.

**Consequences.** Only users with Notes enabled see the tools, and Chorus never builds the
provider for others, so its dependency on the Notes app's classes is safe (scenario "Tool list
and hints"). Grants are set on `notes`.

**Alternatives.** Notes are Markdown files, so `OCP\Files` alone could serve them, but titles,
categories and favorites follow the Notes app's rules, which the provider would have to copy.

## ADR 2: The Notes app's service, named in a comment

**Context.** Notes has no `OCP` API. `OCA\Notes\Service\NotesService` (Notes 6.1.1 on VM 100)
offers `getAll`, `get`, `search`, `create`, `delete` and `getTitleFromContent`; `Note` offers
`getData`, `setTitleCategory`, `setContent` and `setFavorite`, and refuses writes to a read-only
note with `NoteNotWritableException`.

**Decision.** The provider calls these, with a comment naming the internal classes. Unit tests
use stubs in `tests/stubs/OCA/Notes/Service/`. The smoke test runs the real app on 34 and 35
(scenarios "Create a note", "Update a note", "Delete a note").

**Consequences.** A Notes release that changes these classes can break the provider; the smoke
test catches that, and the plan offers the provider to the Notes maintainers once it is stable.
Deleting a note deletes its file, so it goes to the Files trash bin.

**Alternatives.** The Notes REST API over HTTP from inside Nextcloud: needs the user's
credentials and adds a request per call.

## ADR 3: Fields and hints

**Context.** Hints set grant levels.

**Decision.** A note is `{id, title, category, favorite, modified, readonly}`, plus `content` from
`read`, `create` and `update`. `id` is the note's file id. `list` and `read` are readOnly,
`create` has no hint, `update` is destructive and idempotent, `delete` destructive. Reads stop
at 1 MiB, like `files_read` (scenario "Note too large").

**Consequences.** A user with `write` on `notes` can create but not change or delete notes.

**Alternatives.** Returning content from `list`: large and slow for many notes.
