# Proposal

- A bundled `notes` provider: list, read, create, update and delete the user's notes.
- Fields: title, content (Markdown), category, favorite; a missing title comes from the content.
- Notes has no public API, so the provider calls the app's `NotesService`, named in a comment.

## Why

Claude lost its Notes tools when the old Nextcloud MCP server was removed.

## What Changes

- `lib/Providers/Notes/`, registered as app `notes`; five tools with honest hints.
- Stubs of the Notes classes for unit tests; dev stack and package smoke install Notes; docs.

## Non-goals

- No attachments or images. No renaming or deleting categories as a whole.
- No settings (notes folder, file suffix).

## Capabilities

### New Capabilities

- `notes-provider`: the five tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Notes/`, one line in `RegisterBundledProviders`, `tests/stubs/OCA/Notes/`,
dev and CI setup, smoke test, docs.
