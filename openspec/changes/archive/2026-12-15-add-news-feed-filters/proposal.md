# Proposal

- Two News tools for a feed's keyword filter: `news_get_feed_filter` reads it,
  `news_set_feed_filter` replaces or clears it.
- They are the only user-level part of News's API that Chorus lacks.
- Setting a filter marks matching unread items read, so `news_set_feed_filter` is destructive.

## Why

News can hide a feed's items whose title, body or URL holds a keyword. Clients that read feeds for
the user, such as a daily briefing, cannot set it.

## What Changes

- Two tools in `lib/Providers/News/`, News stubs, unit tests, smoke.

## Non-goals

- No change to `news_mark_read`: it already points a `feedId` call to `news_mark_all_read`.
- No updater (admin only in News), `items/updated` sync, `oldestFirst` or utility endpoints.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `news-provider`: the feed filter tools.

## Impact

`lib/Providers/News/`, `tests/stubs/OCA/News/`, smoke, README tools table.
