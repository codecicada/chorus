# Tasks

## 1. Fix

- [x] 1.1 In `tests/Unit/Providers/Deck/DeckToolProviderTest.php`, give the provider an `IDateTimeZone` returning `America/Toronto` and add tests: a date-only `duedate` reaches `CardService::create` as `2030-01-10T00:00:00-05:00`; a date-time without an offset is read in that zone; one with an offset is kept; a stored `2030-01-10T17:00:00Z` comes back as `2030-01-10T12:00:00-05:00`. Then inject `OCP\IDateTimeZone` into `lib/Providers/Deck/DeckToolProvider.php`, parse and format in the user's zone; verify with `composer test:unit -- --filter DeckToolProviderTest`
  - tdd: yes — changes specified behaviour
  - red: `composer test:unit -- --filter DeckToolProviderTest` → `Tests: 20, Assertions: 100, Failures: 3.` (`testADateOnlyDuedateIsMidnightInTheUserZone`, `testADuedateWithoutAnOffsetIsReadInTheUserZone`, `testDuedatesComeBackInTheUserZone`)
  - Acceptance: both scenarios of the delta pass at unit level; the existing Deck tests pass. The first smoke run on Nextcloud 35 still gave `2030-01-09T19:00:00-05:00`: Deck stores the clock time without its zone and reads it as UTC, so the provider now sends UTC (design ADR 1)
- [ ] 1.2 In `scripts/smoke.sh`, set the smoke user's time zone to `America/Toronto` before the Deck checks (restored by the cleanup trap) and check that `deck_create_card` with duedate `2030-01-10` returns `2030-01-10T00:00:00-05:00`; verify with `./scripts/smoke.sh` on 34 and 35
  - tdd: no — integration
  - Acceptance: the check passes on Nextcloud 34 and 35
- [x] 1.3 CHANGELOG `Unreleased`: under Fixed
  - tdd: no — docs
  - Acceptance: one entry

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release a patch, upgrade VM 100.
