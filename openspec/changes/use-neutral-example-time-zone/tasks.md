# Tasks

## 1. Example zone

- [ ] 1.1 Replace the example zone with `America/New_York` in `tests/Unit/Providers/Deck/DeckToolProviderTest.php` and `scripts/smoke.sh`; verify with `composer test:unit -- --filter DeckToolProviderTest` and `./scripts/smoke.sh` on 34 and 35
  - tdd: no — same offset, so the expectations do not move; the existing tests are the check
  - Acceptance: both scenarios of the delta pass with `America/New_York`

## 2. Archived changes

- [ ] 2.1 Under `openspec/changes/archive/`, reword lines that name a deployment (name the Nextcloud and app versions instead) and drop "after merge" deployment steps; replace the example zone in `2026-12-01-fix-deck-duedate-timezone`; verify with `git grep` for the old wording and `openspec validate --specs --strict`
  - tdd: no — documentation
  - Acceptance: `git grep` finds no deployment names or the old zone in the repository

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
