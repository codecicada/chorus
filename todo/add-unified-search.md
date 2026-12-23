---
slug: add-unified-search
title: Search every app with one tool
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Finding everything about one subject takes a call per app, and some apps have no search tool.

## What

Sixth of ten planned changes. Needs `cap-oauth-clients`, so that caps apply to results.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tool:** `chorus_search` with `query`, optional `apps` and `limit`. Results are grouped by app, with
title, excerpt, link and any id a follow-up tool can use.

**Build:** `lib/Providers/Search/`, registered under app id `chorus`. It calls Nextcloud's
`OC\Search\SearchComposer`, which is internal because no public API runs a unified search. Both
supported versions have the same method names.

**Rules the spec must state:**

- Use a fixed map from search provider to Chorus app: `files` and `systemtags` to `files`,
  `calendar` and `tasks` to `calendar`, `contacts` to `contacts`, and so on. Leave out any provider
  not in the map, such as `users` and `settings`.
- Search an app only if the user has it enabled and holds at least `read` on it, cap included.
- Leave out external providers, which would send the query off the server.
- One failing app gives a note in the result, not a failed search.
- Mark titles and excerpts as untrusted.

**First task:** list the real search provider ids for Deck, Talk, Notes and Collectives in the
development container, and whether each returns a usable id.

**Done when:** a user with `none` on Talk gets no Talk result, title or count.

## Open questions

- Which search provider ids do Deck, Talk, Notes and Collectives use, and does each result hold an id
  that a follow-up tool can use?
