# Tasks

## 1. Provider

- [x] 1.1 Add stubs under `tests/stubs/OCA/Deck/` for the Deck 1.18.7 classes the provider calls (`Service\BoardService`, `Service\StackService`, `Service\CardService`, `Db\Card`, `Model\OptionalNullableValue`, `StatusException`, `NoPermissionException`, `BadRequestException`), loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding; each stub names the Deck version it copies
  - Acceptance: PHPUnit can mock the three services and `Card`
- [x] 1.2 Add `tests/Unit/Providers/Deck/DeckToolProviderTest.php` for: the six tool names, hints and schemas; list boards (deleted skipped); list cards (stacks in order, card fields, archived skipped); create (arguments to `CardService::create`, bad duedate); update (current values re-sent, only given fields change, empty duedate clears, done and archived, no field, not found); move (`reorder`, default order); delete; exception mapping (`DoesNotExistException`, `NoPermissionException`, `StatusException`). Then add `lib/Providers/Deck/DeckToolProvider.php`; verify with `composer test:unit -- --filter DeckToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter DeckToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Deck\DeckToolProvider" not found`. Found on Nextcloud 35 (Deck 1.19.3) and fixed: `done must be datetime` from Deck's validator, and `color` typed `?OptionalNullableValue`; see design ADR 3
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'deck' => DeckToolProvider::class` to `lib/Listener/RegisterBundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter RegisterBundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Deck/` that the provider adds

## 2. Integration

- [x] 2.1 Install Deck in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` on 34 and 35
  - tdd: no — environment setup
  - Acceptance: Deck is enabled on Nextcloud 34 and 35 in both setups
- [x] 2.2 In `scripts/smoke.sh`, grant `delete` on `deck`; create a board with two stacks through Deck's REST API (the tools do not create boards); create a card with a description and due date, list it, rename it and check the description and due date stay, mark it done, move it to the second stack, delete it and check it is gone; delete the board in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real Deck app
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table and roadmap, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release, upgrade VM 100 (Deck 1.18.7 is installed there), grant `chorus` on `deck`.
