# Tasks

## 1. Provider

- [x] 1.1 Add `tests/stubs/OCA/Deck/Db/Stack.php` and `create`, `find`, `update`, `delete` to `tests/stubs/OCA/Deck/Service/StackService.php` (Deck 1.18.7 signatures, same in 1.19.3); in `tests/Unit/Providers/Deck/DeckToolProviderTest.php` cover: the four tools and hints; create (given order, and default after the last stack); rename keeps board and order; move renumbers the board's stacks through `update` (Deck's `reorder` leaves the moved stack in place); delete returns `{"deleted"}`; empty title refused; unknown stack. Then add the tools to `lib/Providers/Deck/DeckToolProvider.php`; verify with `composer test:unit -- --filter DeckToolProviderTest`
  - tdd: yes — new tools
  - red: not run locally (Docker engine down on the dev machine); CI runs `composer test:unit` on the PR
  - Acceptance: every scenario of the delta passes at unit level, and the existing Deck tests still pass

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, in the Deck section: create a stack, rename it, move it first, delete it, each checked with `deck_list_cards`; verify with `./scripts/smoke.sh` on 34 and 35 (CI)
  - tdd: no — integration through Deck's stack service on two Deck versions
  - Acceptance: every new smoke check passes on Nextcloud 34 (Deck 1.18) and 35 (Deck 1.19)
- [x] 2.2 Docs: README tools table (four stack tools), CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the README lists sixteen Deck tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
