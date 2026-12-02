# Proposal

- A bundled `collectives` provider: list the user's collectives, list pages (with a title
  filter), read a page's Markdown, create a page and replace a page's content.
- Collectives has no public API, so the provider calls its `CollectiveService` and
  `PageService`, named in a comment; they check membership and edit rights. Content goes through
  the page's file, as the Text editor's own saves do.
- An update needs the page's ETag from a read; Text resolves an edit made while someone has the
  page open.

## Why

A collective is a team wiki; clients could not read it or keep it up to date.

## What Changes

- `lib/Providers/Collectives/`, five tools; stubs; Collectives in the dev stack, CI and smoke.

## Non-goals

- No moving, renaming, trashing or restoring pages, no attachments, tags, emojis or templates,
  no full-text search, and no creating or managing collectives or their members.

## Capabilities

### New Capabilities

- `collectives-provider`: the five tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Collectives/`, one line in `BundledProviders`, `tests/stubs/OCA/Collectives/`,
dev and CI setup (Collectives needs the Teams app, `circles`), smoke test, docs.
