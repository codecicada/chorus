# Tasks

## 1. Provider

- [x] 1.1 Add `getCreatedAt(): int` and `getLastModified(): int` to `tests/stubs/OCA/Deck/Db/Card.php` (Deck 1.18.7 types: both unix seconds). In `tests/Unit/Providers/Deck/DeckToolProviderTest.php`, cover "Card dates" (a card created, modified and done at fixed UTC times, user zone `America/Toronto`, through `deck_list_cards`) and "A card not done". Run them, then add `created`, `lastModified` and `doneAt` to `fields()` in `lib/Providers/Deck/DeckToolProvider.php`, formatted with `format()` in the user's zone.
  - tdd: yes — new output fields
  - red: `composer test:unit -- --filter DeckToolProviderTest` (composer:2 container) → `Failed asserting that null is identical to '2026-12-01T10:00:00-05:00'` in `testCardDates`; 2 failures (`testListCardsByStack`, `testCardDates`) and the warning `Undefined array key "doneAt"` in `testACardNotDone`
  - Acceptance: `./scripts/dev.sh composer test:unit -- --filter DeckToolProviderTest` passes; the existing Deck tests still pass.
- [x] 1.2 In the `deck_list_cards` description, say each card carries `created`, `lastModified` and `doneAt`, and that Deck also updates `lastModified` when it reorders the cards of a column, so a card's age is `doneAt` or `created`.
  - tdd: no — description text; reviewed in the diff.
  - Acceptance: `git grep -n "reorders" -- lib/Providers/Deck/DeckToolProvider.php` prints one line.

## 2. Integration and docs

- [ ] 2.1 In `scripts/smoke.sh`, check that `deck_create_card` returns `created` and `lastModified` as ISO 8601 and `doneAt` `null`, and that `deck_update_card` with `done` `true` returns a `doneAt`.
  - tdd: no — integration through Deck on two Deck versions.
  - Acceptance: the new smoke checks pass on Nextcloud 34 and 35 (CI).
- [x] 2.2 CHANGELOG `Unreleased`: the three card dates and the `lastModified` caveat.
  - tdd: no — docs.
  - Acceptance: `Unreleased` names `created`, `lastModified` and `doneAt`.

## 3. Checks

- [x] 3.1 `./scripts/dev.sh composer lint` and `./scripts/dev.sh composer test:unit` pass.
  - tdd: no — the suites are the check.
- [ ] 3.2 Every CI check is green on the pull request.
  - tdd: no — the CI run is the check.
