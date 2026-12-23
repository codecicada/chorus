# Proposal

- Two tools for the user's trash: `files_trashbin_list` and `files_trashbin_restore`.
- A restore never overwrites, and returns the path where the item landed.
- A restore needs the `write` grant.

## Why

Clients make mistakes. Undoing a delete today means opening the web interface. Undo also makes every
later write tool safer.

## What Changes

- A bundled provider in `lib/Providers/Trash/` under the app id `files_trashbin`, stubs, unit tests,
  smoke.

## Non-goals

- No tool empties the trash or deletes from it.
- No restore of one file out of a deleted folder: the folder comes back whole.
- Old versions of a file: a change of their own.

## Capabilities

### New Capabilities

- `trash-provider`: the trash tools.

### Modified Capabilities

None.

## Impact

`lib/Providers/Trash/`, one line in `lib/Tools/BundledProviders.php`, smoke, docs, store description.
