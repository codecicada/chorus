# Proposal

- Seven News tools manage feeds and folders: `add_feed`, `rename_feed`, `move_feed`,
  `delete_feed`, `create_folder`, `rename_folder`, `delete_folder`, through News's own services.
- `news_add_feed` returns the new feed, or says the feed already exists or no feed was found.
- The two deletes are destructive: a feed's items, and a folder's feeds and their items, go too.

## Why

Clients can read feeds and mark items, but cannot subscribe to a feed or tidy feeds into folders.

## What Changes

- Seven tools in `lib/Providers/News/`, News stubs, smoke.

## Non-goals

- No OPML import or export, no feed credentials or full-text setting, no nested folders, no undo
  of a delete (News's web interface keeps one for 10 minutes; its API does not).

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `news-provider`: the feed and folder tools.

## Impact

`lib/Providers/News/`, `tests/stubs/OCA/News/`, smoke, README tools table.
