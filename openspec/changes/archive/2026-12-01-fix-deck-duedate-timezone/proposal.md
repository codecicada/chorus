# Proposal

- A Deck `duedate` without an offset is read in the calling user's time zone, not UTC.
- Due dates come back with the user's offset, as Calendar's times do.
- Found in the 0.6.0 production check: `2030-01-10` showed on 9 January in Toronto.

## Why

A due date the user gives as a day lands on the evening before for anyone west of UTC.

## What Changes

- `DeckToolProvider` takes `IDateTimeZone`, parses and formats `duedate` in the user's zone.
- Unit tests, smoke check, CHANGELOG.

## Non-goals

- No change to stored due dates already set. No start dates.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `deck-provider`: due dates are read and returned in the user's time zone.

## Impact

`lib/Providers/Deck/DeckToolProvider.php`, its test, `scripts/smoke.sh`, CHANGELOG.
