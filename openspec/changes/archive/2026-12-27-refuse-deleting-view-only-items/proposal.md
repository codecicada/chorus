# Proposal

- `files_delete` and `notes_delete` refuse an item inside a share with download disabled.
- This is the rule `files_move` and `files_copy` already follow.
- The user can still delete the share itself, which only leaves it.

## Why

`files_move` and `files_copy` refuse items in such a share. Deleting should follow the same rule, so a client gets one answer for one kind of share.

## What Changes

- `files_delete` gives `Not permitted: /<path>`, and `notes_delete` gives `Not permitted: note <id>`. Nothing is deleted.

## Non-goals

- No change to other shares, to `files_write` or to the trash tools.
- No new setting.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `files-provider`, `notes-provider`.

## Impact

`lib/Providers/Files/`, `lib/Providers/Notes/`, their tests, `scripts/smoke.sh`.
