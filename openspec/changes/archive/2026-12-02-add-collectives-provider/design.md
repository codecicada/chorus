# Design

## ADR 1: Where the provider plugs in

**Context.** `lib/Tools/BundledProviders.php` lists bundled providers by app id; Chorus builds a
provider only for users with that app enabled.

**Decision.** A bundled provider in `lib/Providers/Collectives/` under the app id
`collectives`, tools published as `collectives_<name>` (scenario "Tool list and hints").

**Consequences.** Only users with Collectives enabled see the tools. Grants are set on
`collectives`.

**Alternatives.** The Files provider on the collective's folder: skips Collectives' membership
and edit levels.

## ADR 2: Collectives' services, named in a comment

**Context.** Collectives has no `OCP` API. `OCA\Collectives\Service\CollectiveService::getCollectives()`
and `PageService::findAll()`, `findByString()`, `find()`, `getPageFile()`, `create()`,
`verifyEditPermissions()` and `touch()` (Collectives 4.8.0) check that the user is a member and,
for writes, that the member's level may edit; they throw the app's `NotFoundException`,
`NotPermittedException` and `MissingDependencyException`.

**Decision.** The provider calls these, with a comment naming them, and maps the exceptions to
`Not found: collective <id>`, `Not found: page <id>` and `Not permitted: collective <id>`. Unit
tests use stubs in `tests/stubs/OCA/Collectives/`; the smoke test runs the real app on 34 and 35
(scenarios "Read-only member", "Pages of a collective").

**Consequences.** A Collectives release that changes these signatures breaks the provider; CI on
35 shows it.

**Alternatives.** Collectives' OCS API over HTTP: needs the user's credentials, and has no route
for page content.

## ADR 3: Content through the page file, with an ETag

**Context.** A page is a Markdown file; the Text editor reads and writes that file, and the
Collectives API has no content route. Text listens to outside writes (`NodeWrittenEvent`): it
resets an editing session that has no unsaved changes, and otherwise keeps the changes and lets
the editor resolve the conflict (Text 8.0.1 on Nextcloud 34, a `DocumentContentUpdated` event on
Text 9.0.2 on 35).

**Decision.** `read_page` reads the file from `getPageFile()` and returns its ETag. `update_page`
checks edit rights, compares the ETag, writes with `putContent()`, then calls `touch()`, which
records the user as last editor and notifies members as a save in the web editor does.
`create_page` calls `create()` (subpage order, push update), then writes `content` the same way
(scenarios "Create a page with content", "Stale ETag").

**Consequences.** A write while someone edits the page is resolved by Text, not lost silently.
Checked by hand on Nextcloud 35 (Text 9.0.2): with the page open in the editor, an update made the
editor show "The file was overwritten", the new and the old version side by side, and a choice
between the remote version and the local one, even with no local edits. Choosing the local one
overwrites the provider's write: that is the editing user's call. Content is replaced whole; the
client sends the full Markdown.

**Alternatives.** Text's own session API: a protocol of steps for live editors, not for one-shot
writes.

## ADR 4: Hints

**Decision.** The three list and read tools readOnly; `create_page` no hint (it adds);
`update_page` destructive and idempotent (it replaces content).

**Consequences.** `write` on `collectives` can create pages; replacing content needs `delete`,
as `notes_update` does.
