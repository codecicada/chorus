# Tasks

## 1. Provider

- [x] 1.1 In `tests/stubs/OCA/News/Service/` add the methods the tools call (`FeedServiceV2::create`, `fetch`, `purgeDeleted`, `find`, `update`, `delete`; `FolderServiceV2::create`, `rename`, `find`, `delete`) and the two exception classes if missing; in `tests/Unit/Providers/News/NewsToolProviderTest.php` cover: the thirteen tools and hints; add a feed (purge, create, fetch, feed returned); feed exists; no feed; non-http URL; unknown folder on add and move; rename and move (to a folder, to `null`); empty title or name; create and rename a folder; delete a feed and a folder; unknown feed and folder. Then extend `NewsToolProvider`, with the feed fields of `list_feeds` in one helper; verify with `composer test:unit -- --filter NewsToolProviderTest`
  - tdd: yes — new tools
  - red: `composer test:unit -- --filter NewsToolProviderTest` → `Tests: 34, Assertions: 101, Errors: 6, Failures: 9`, among them `testAddAFeedAsNewsApiDoes` and `testPublishesThirteenToolsWithHonestHints` (no `add_feed` tool)
  - Acceptance: every scenario of the delta passes at unit level, and the existing News tests still pass

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, News section: grant `news` `delete`; subscribe with `news_add_feed` instead of News's API; add it again; a URL without a feed; create, rename a folder; move the feed in and out; rename it; unknown folder; a second feed in a folder, then `news_delete_folder` takes both; `news_delete_feed` at the end (keep the API delete in the trap as a fallback); verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through News's services and database
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.2 Docs: README tools table (seven News tools), CHANGELOG `Unreleased`, the class comment
  - tdd: no — docs
  - Acceptance: the README lists thirteen News tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
