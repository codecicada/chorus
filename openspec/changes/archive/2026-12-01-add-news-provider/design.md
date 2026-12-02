# Design

## ADR 1: Where the provider plugs in

**Context.** `lib/Tools/BundledProviders.php` lists bundled providers by app id; Chorus builds a
provider only for users with that app enabled.

**Decision.** A bundled provider in `lib/Providers/News/` under the app id `news`, tools
published as `news_<name>` (scenario "Tool list and hints").

**Consequences.** Only users with News enabled see the tools. Grants are set on `news`.

**Alternatives.** News's REST API over HTTP from inside Nextcloud: needs the user's credentials.

## ADR 2: News's services, named in a comment

**Context.** News has no `OCP` API. `OCA\News\Service\ItemServiceV2`, `FeedServiceV2` and
`FolderServiceV2` (News 29.0.0) take the user id and find only that user's rows
(`findFromUser`), throwing `ServiceNotFoundException` otherwise. News's own API controllers call
them the same way, with no other check.

**Decision.** The provider calls `FeedServiceV2::findAllForUser()` and `read()`,
`FolderServiceV2::findAllForUser()` and `read()`, and `ItemServiceV2::find()`,
`findAllWithFilters()`, `findAllInFeedWithFilters()`, `findAllInFolderWithFilters()`, `read()`,
`star()`, `readAll()` and `newest()`, and maps `ServiceNotFoundException` to `Not found: ...`.
Unit tests use stubs in `tests/stubs/OCA/News/`; the smoke test runs the real app on 34 and 35.

**Consequences.** A News release that changes these signatures breaks the provider; CI shows
it.

**Alternatives.** Reading News's tables directly: skips its user scoping.

## ADR 3: Item lists and plain text

**Context.** News pages by item id (`offset` is the last id seen) and filters by type
(`ListType`: feed, folder, starred, all, unread). Bodies are HTML.

**Decision.** `list_items` maps `feedId` and `folderId` to the feed and folder queries with
`hideRead = unreadOnly`, `starred` to `ListType::STARRED`, and otherwise `ListType::UNREAD` or
`ALL_ITEMS`; `before` is News's offset, newest first. Bodies are turned into text with
`strip_tags`, entity decoding and whitespace folding; `excerpt` is the first 300 characters
(scenarios "Read an item", "Page back").

**Consequences.** Links and images in a body are lost in `excerpt` and `body`; `url` points to
the article.

**Alternatives.** HTML bodies: long and noisy for a model.

## ADR 4: Bulk changes check every id first

**Context.** `ItemServiceV2::read()` and `star()` change one item each and throw for an unknown
one, so a loop would leave earlier items changed.

**Decision.** `mark_read`, `mark_unread` and `set_starred` with `itemIds` call `find()` for every
id first, then change them. Feed, folder and all go through `FeedServiceV2::read()`,
`FolderServiceV2::read()` and `ItemServiceV2::readAll()` with a ceiling: `newestItemId`, or
`newest()` at call time (scenarios "Ceiling", "One unknown item among several").

**Consequences.** An item fetched while the tool runs, after the ceiling, stays unread.

**Alternatives.** No ceiling: marks items the client never saw.

## ADR 5: Hints

**Decision.** The three list and read tools readOnly; `mark_read`, `mark_unread` and
`set_starred` idempotent and not destructive: they flip flags the user can flip back.

**Consequences.** `write` on `news` can mark and star; nothing in this provider needs `delete`.
