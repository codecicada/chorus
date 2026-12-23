# Design

## Context

Nextcloud has no public API that runs a unified search. `core/Controller/UnifiedSearchController.php`
uses the private `OC\Search\SearchComposer` and `OC\Search\SearchQuery`: `getProviders()`,
`buildFilterList()`, then `search()`. Both classes have the same code in 34.0.6 and 35.0.3. In
34.0.7 and 35.0.4 `getProviders()` takes the user first, and the composer checks that the user has the
app that registers a search provider.
`getProviders()` keeps the last registration of an id, and `search()` runs the first.

Search providers seen in the development container (Nextcloud 35.0.3, Calendar 6.7.2, Contacts
8.10.2, Tasks 0.18.1, Deck 1.19.4, Talk 25.0.10, Notes 6.1.2, News 30.0.0, Collectives 4.9.0, Whiteboard 2.1.3):

| Id | Registered by | Ids in a hit | Read from |
|---|---|---|---|
| `files` | files | path | attribute `path` |
| `systemtags` | systemtags | path; the "All tagged" entries have none | attribute `path` |
| `calendar` | dav | calendar, event | base64 WebDAV address in the link |
| `tasks` | dav, only with the Tasks app | calendar, task | link |
| `contacts` | dav | address book, not the card's id | link |
| `notes` | notes | note | link |
| `search-deck-card-board` | deck | board or card | link |
| `search-deck-comment` | deck | board, card, comment | link |
| `talk-conversations` | spreed | conversation token | attribute `conversation` |
| `talk-message` | spreed | token, message | attributes |
| `news_item`, `news_feed`, `news_folder` | news | item, feed, folder | link |
| `collectives` | collectives | none, the link holds the name | |
| `collectives-pages`, `collectives-page-content` | collectives | collective, page | link |
| `users`, `settings`, `appstore`, `circles`, `comments` | not mapped | | |

`talk-message-current` answers only on a conversation's page. Whiteboard has no search provider; its
boards are files.

Things Nextcloud leaves to the caller:

- Search providers are registered when apps load, before Chorus signs a token's user in. So one can be
  registered for an app that the user does not have. Nextcloud checks this since 34.0.7 and 35.0.4.
- Notes matches and quotes note content through the file API, which does not apply a share's disabled
  download. WebDAV does.
- The calendar search also finds events in a calendar that is in the trash bin.
- Talk and the calendar search drop hits (an expired message, an unreadable event) after they read a
  page, so a short page is not always the last.

## Decision

Seam: `lib/Tools/BundledProviders.php` and the `IToolProvider` contract, with
`GrantResolver::effective()` for the grants.

1. **A fixed map, `SearchSources`** ("A search provider outside the map"). It names each search
   provider, the app that registers it and the Chorus apps it needs. It fails closed: another id, a
   known id from another app, or a provider flagged external is not called. `UnifiedSearch` reads
   the registrations from `OC\AppFramework\Bootstrap\Coordinator`, as the composer does, and refuses
   an id that two apps register ("An id that two apps register"). It fills the arguments of
   `getProviders()` by parameter name, so it works before and after the change of its signature.
2. **The provider asks for grants itself** ("Grant none on Talk"). Chorus checks the grant on
   `chorus` only, and the tool reads other apps' data. `GrantResolver` is injected like any service:
   it depends on no provider, so there is no cycle, and the container gives the registry's own
   instance. A later cap in `effective()` applies here without a change.
3. **Tag hits need `files` and `systemtags`** ("Tag hits need both grants"). A hit shows a file and
   its tags' names, and each app has its own grant.
4. **One refusal for an app that is unknown, not enabled, not granted or not searchable**
   ("An app the user may not search"). `apps` has no `enum`, whose message would differ.
5. **Content a share withholds hides the whole hit** ("A note in a share without download"), not
   just the excerpt: the hit alone says that the content holds the text.
6. **Hits in a deleted calendar are dropped** ("A calendar in the trash bin"), as the calendar tools
   do. Where hits can be dropped from a page, up to three pages are read to fill the limit.
7. **A failing search provider gives a warning** ("One failing search provider"). The log has the
   exception; the client gets the app's name.
8. **Bounds** ("Many hits"): 25 hits an app and 100 in all, shared evenly, 200 characters a title,
   300 an excerpt. Links over 2,000 characters or not `http(s)` are emptied. Search providers of one
   app take turns, so files found by name do not push out files found by tag.
9. **Ids are read from attributes, else from links** ("Ids for a follow-up tool"). A link of another
   shape gives no id rather than a wrong one.

New pieces: `SearchToolProvider`, `SearchSources`, `UnifiedSearch` (the only class that touches
Nextcloud's private ones) and the `OC\` stubs. No new dependency,
config key or migration.

## Consequences

- A release of an app that renames its search provider drops out of the search until the map follows.
- An app store app that adds a search provider is not searched until it is in the map.
- File hits include files that other apps keep in the user's files, such as Collectives pages and
  Talk attachments, as `files_search` does. The grant on `files` covers them.
- Contact hits give the address book but no contact id; `contacts_search` gives it.
- A search runs up to 16 search providers in turn. `apps` narrows it.
- If a search provider breaks while Nextcloud lists them, the tool fails, as Nextcloud's own search
  does.

## Alternatives

- **Call each provider's own list or search tool.** Rejected: Talk, News and Deck have none that
  searches content, and Nextcloud already ranks and links the hits.
- **Search whatever is registered, minus a block list.** Rejected: a new app would be searched
  without a grant that covers it.
- **Let the grant on `files` alone cover tag hits.** Rejected: it would show tag names to a user
  with `none` on `systemtags`.
