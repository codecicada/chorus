# Proposal

- A bundled `news` provider: list feeds and folders, list and read items, mark items read or
  unread (one by one, by feed, by folder or all), and star them.
- News has no public API, so the provider calls the app's `ItemServiceV2`, `FeedServiceV2` and
  `FolderServiceV2`, named in a comment. They only find the user's own rows.
- Item bodies come back as plain text, times in the user's time zone.

## Why

Clients could not mark a feed read or star an item; reading the news had to happen in the web
interface.

## What Changes

- `lib/Providers/News/`, six tools with honest hints; stubs; News in the dev stack, CI and smoke.

## Non-goals

- No subscribing, renaming, moving or deleting feeds and folders (deleting a feed deletes its
  items, with no undo). No feed filters, no sharing items.

## Capabilities

### New Capabilities

- `news-provider`: the six tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/News/`, one line in `BundledProviders`, `tests/stubs/OCA/News/`, dev and CI
setup, smoke test, docs.
