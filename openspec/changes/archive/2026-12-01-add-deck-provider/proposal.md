# Proposal

- A bundled `deck` provider: list boards and their cards; create, update, move and delete cards.
- Card fields: title, description, due date, done, archived; boards and stacks are read-only.
- Deck has no public API, so the provider calls Deck's services, named in a comment.

## Why

Claude lost its Deck tools when the old Nextcloud MCP server was removed.

## What Changes

- `lib/Providers/Deck/`, registered as app `deck`; six tools with honest hints.
- Stubs of the Deck classes for unit tests; dev stack and package smoke install Deck; docs.

## Non-goals

- No creating, renaming or deleting boards or stacks. No labels, assignees, comments or
  attachments as inputs.

## Capabilities

### New Capabilities

- `deck-provider`: the six tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Deck/`, one line in `RegisterBundledProviders`, `tests/stubs/OCA/Deck/`,
dev and CI setup, smoke test, docs.
