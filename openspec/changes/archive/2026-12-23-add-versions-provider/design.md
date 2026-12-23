# Design

Seam: `lib/Tools/BundledProviders.php`

## ADR 1: The app's internal version manager

**Context.** Nextcloud has no `OCP` API for versions. `OCA\Files_Versions\Versions\IVersionManager`
picks the backend of the file's storage; `LegacyVersionsBackend` is the default. The interfaces and
the rollback are the same in Nextcloud 34.0.6 and 35.0.3. The app is enabled by default.

**Decision.** A provider in `lib/Providers/Versions/` under the app id `files_versions` calls
`getVersionsForFile()` and `rollback()`, with a comment naming the classes (scenarios "Tool list and
hints", "List the versions of a replaced file"). Unit tests use stubs in
`tests/stubs/OCA/Files_Versions/`; the smoke test runs the real app.

**Consequences.** The tools disappear when an admin disables the app. Grants are set on
`files_versions`, apart from `files`: a user with `none` on `files` still lists versions through the
fallback `read` until an admin sets `files_versions` to `none` too. A Nextcloud release that
changes these signatures breaks the provider; CI on 35 shows it.

**Alternatives.** The WebDAV versions endpoint: needs the user's credentials.
`OCA\Files_Versions\Storage`: skips other backends and the permission check.

## ADR 2: A revision is looked up, never trusted

**Context.** The default backend builds a file path from the revision id. It also lists the file as
it is now, under its modification time.

**Decision.** `restore` compares the given text with the revisions the backend lists for that file,
and passes on the version object it finds (scenario "Unknown revision"). It refuses the current one
(scenario "Current version"). Revisions are strings, because `IVersion` allows text ids.

**Consequences.** One more listing per restore. A path in place of a revision reaches no file.

**Alternatives.** Pass the id to the backend: a client could then name a file of its choice.

## ADR 3: Confirm the rollback

**Context.** `rollback()` returns `false` when it changed nothing, throws Sabre's `Forbidden` when
the user may not update the file, and has no declared return type: some backends return nothing.

**Decision.** `false` is a tool error, `Forbidden` is a tool error that names the missing permission,
and with no return value the file's ETag must have changed (scenarios "Rollback fails", "Read-only
share").

**Consequences.** The client never hears of a restore that did not happen.

**Alternatives.** Treat no return value as success, as Nextcloud does: hides a failure.

## ADR 4: The replaced content

**Context.** The default backend copies the file to a version named by its modification time before
it restores, unless a version with that name exists. It does not report a failed copy. Versions
expire by age and by quota.

**Decision.** `restore` needs `delete` (`destructive: true`). After it, the provider lists the
versions again and returns the replaced content's revision as `replacedRevision`, or `null`
(scenarios "Restore a version", "Replaced content not kept"). The tool description says that
versions expire.

**Consequences.** A client can undo a restore at once and knows when it cannot. Versions are named
by the second: when a file is written twice in one second, Nextcloud keeps only the first of the two
texts under that name, so a restore right after loses the second and `replacedRevision` names the
first. The provider cannot see this. The current and the replaced version are found by the file's
modification time, as the default backend dates them: with a backend that dates versions otherwise,
no version is marked current and `replacedRevision` is `null`.

**Alternatives.** Grant level `write`: the version that undoes the restore can expire.
