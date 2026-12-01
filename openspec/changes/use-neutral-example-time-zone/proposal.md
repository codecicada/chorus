# Proposal

- Deck spec scenarios, unit tests and the smoke test use `America/New_York` as the example zone.
- Archived changes drop notes about one particular deployment.
- No behaviour changes: the new zone has the same UTC−05:00 offset in January.

## Why

Examples and change records in a public repository should be about Chorus, not about any one
installation of it.

## What Changes

- `deck-provider` scenarios: `America/New_York`.
- `DeckToolProviderTest` and `scripts/smoke.sh`: the same zone.
- `openspec/changes/archive/`: deployment notes reworded or removed.

## Non-goals

- No change to how due dates are read or shown.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: the example zone in two scenarios.

## Impact

`openspec/specs/deck-provider/spec.md` (on archive), one test file, `scripts/smoke.sh`, archived
change files.
