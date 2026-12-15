# Tasks

## 1. Provider

- [x] 1.1 Stubs: add `tests/stubs/OCA/News/Service/FilterService.php` (`findByFeedId`, `sanitizeAndValidateFilterKeywords`, `insert`, `update`, `delete`, `clearAndReapplyFilter`), `tests/stubs/OCA/News/Db/Filter.php` (feed id and the three keyword fields) and `tests/stubs/OCA/News/Service/Exceptions/ServiceValidationException.php`, with News 29.0.0's signatures; verify with `./scripts/dev.sh composer lint`
  - tdd: no — test scaffolding, exercised by 1.2
  - Acceptance: lint passes; each stub names News 29.0.0 in its class comment
- [x] 1.2 In `tests/Unit/Providers/News/NewsToolProviderTest.php` (and the two hints in `tests/Unit/Tools/BundledHintsTest.php`) cover: the sixteen tools and hints; get a filter (none, and saved keywords as lists); set a filter (insert when none, update when one, `marked` from `clearAndReapplyFilter`); clear with no lists (delete, then reapply); a comma in a keyword changes nothing; News's validation message passed through; unknown feed on get and set. Then add `get_feed_filter` and `set_feed_filter` to `lib/Providers/News/NewsToolProvider.php` with `FilterService` injected; verify with `./scripts/dev.sh composer test:unit -- --filter NewsToolProviderTest`
  - tdd: yes — new tools
  - red: `./scripts/dev.sh composer test:unit -- --filter NewsToolProviderTest` → `Tests: 47, Assertions: 0, Errors: 47.` (`NewsToolProvider::__construct(): Argument #4 ($dateTimeZone) must be of type OCP\IDateTimeZone, MockObject_FilterService_... given`: no `FilterService` yet)
  - Acceptance: every scenario of the delta passes at unit level, and the existing News tests still pass

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, News section: `news_set_feed_filter` with `titleKeywords` `["First"]` on the smoke feed gives `marked` `1` and leaves only `Second item` unread; `news_get_feed_filter` returns it; a comma in a keyword is refused; clearing returns three empty lists and marks nothing unread; extend the hint check with both tools; verify with `./scripts/smoke.sh`
  - tdd: no — integration through News's services and database
  - Acceptance: every new smoke check passes
- [x] 2.2 Docs: README tools table (two News tools), CHANGELOG `Unreleased`, the provider's class comment
  - tdd: no — docs
  - Acceptance: the README lists sixteen News tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
