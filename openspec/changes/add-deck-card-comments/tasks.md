# Tasks

## 1. Comment tools

- [x] 1.1 Add a stub of `OCA\Deck\Service\CommentService` (Deck 1.18.7 signatures: `list`, `create`, `update`, `delete`, returning `OCP\AppFramework\Http\DataResponse`) under `tests/stubs/OCA/Deck/Service/`, loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding
  - Acceptance: PHPUnit can mock `CommentService`
- [x] 1.2 Add tests in `tests/Unit/Providers/Deck/DeckToolProviderTest.php`: the ten tool names and hints; list (limit, newest first, field mapping from Deck's formatted comments); add (with and without `replyTo`); update; delete; Deck's refusals (`NoPermissionException` → `Not permitted: card <id>`, its author message, `BadRequestException` message, `NotFoundException`). Then add the four tools to `lib/Providers/Deck/DeckToolProvider.php`, taking `CommentService`; verify with `composer test:unit -- --filter DeckToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter DeckToolProviderTest` → `Tests: 26, Assertions: 111, Errors: 5, Failures: 3.`
  - Acceptance: every scenario of the delta passes at unit level

## 2. Integration and docs

- [ ] 2.1 In `scripts/smoke.sh`, on the smoke card before it is deleted: add a comment, add a reply, list them newest first, update the first, delete the reply; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real Deck app
  - Acceptance: the checks pass on Deck 1.18.7 and 1.19.3
- [x] 2.2 README tool table and CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the README lists the ten Deck tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release, upgrade VM 100.
