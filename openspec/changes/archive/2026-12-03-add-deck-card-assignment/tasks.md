# Tasks

## 1. Provider

- [x] 1.1 Add `tests/stubs/OCA/Deck/Service/AssignmentService.php` (and its line in `tests/bootstrap.php`); in `tests/Unit/Providers/Deck/DeckToolProviderTest.php` cover: the two tools and hints; `assignedUsers` on listed and returned cards (users only); assign and unassign (called with the card and user, card returned); assign twice and unassign an absent user (Deck not called, card returned); Deck's refusal message passed through; unknown card. Then add `AssignmentService` to `DeckToolProvider`; verify with `composer test:unit -- --filter DeckToolProviderTest`
  - tdd: yes — new tools and a new field
  - red: `composer test:unit -- --filter DeckToolProviderTest` → 8 failures, among them `testCardsCarryTheirAssignedUsersOnly` and `testAssignAUser` (no `assign_user` tool, no `assignedUsers` field)
  - Acceptance: every scenario of the delta passes at unit level, and the existing Deck tests still pass

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, in the Deck section: assign the signed-in user to the smoke card, list it with `assignedUsers`, assign again (same card), unassign, unassign again; a user not on the board refused; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through Deck's assignment service on two Deck versions
  - Acceptance: every new smoke check passes on Nextcloud 34 (Deck 1.18) and 35 (Deck 1.19)
- [x] 2.2 Docs: README tools table (`deck_assign_user`, `deck_unassign_user`), CHANGELOG `Unreleased`, the class comment naming `AssignmentService`
  - tdd: no — docs
  - Acceptance: the README lists twelve Deck tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
