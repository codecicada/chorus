# Tasks

## 1. Shares

- [x] 1.1 Set `destructive: true` on `share` and `update_share` in `lib/Providers/Shares/SharesToolProvider.php`, keep `update_share` idempotent, and say in the `list_shares` description that a link's `url` opens it without signing in
  - tdd: yes — `testPublishesFourToolsWithHonestHints` and a new write-grant test fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter SharesToolProviderTest` → `SharesToolProviderTest::testAWriteGrantOnlyLists` Failed asserting that two arrays are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter SharesToolProviderTest`
  - Acceptance: hints are `share [false, true, false]`, `update_share [false, true, true]`; a `write` grant allows only `list_shares` (`testAWriteGrantCannotUnshare` becomes `testAWriteGrantOnlyLists`)

## 2. News

- [x] 2.1 Add `news_mark_all_read` (exactly one of `feedId`, `folderId`, `all`, plus `newestItemId`; destructive and idempotent) in `lib/Providers/News/NewsToolProvider.php`; `mark_read` takes `itemIds` only and refuses `feedId`, `folderId` or `all` with `Use news_mark_all_read to mark a feed, a folder or everything read`
  - tdd: yes — the hints test, the write-grant test and the moved bulk tests fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter NewsToolProviderTest` → `NewsToolProviderTest::testMarkAllReadNeedsExactlyOneTarget` Failed asserting that two strings are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter NewsToolProviderTest`
  - Acceptance: the "Mark items read" scenarios and the 14-tool hint list match passing tests; a `write` grant allows every tool except `mark_all_read`, `delete_feed` and `delete_folder`
- [x] 2.2 State the purge in the `add_feed` description: it first removes feeds deleted more than 10 minutes ago, as News does
  - tdd: no — description text only; the behaviour is unchanged
  - Acceptance: the description names the purge

## 3. Smoke, docs and changelog

- [x] 3.1 In `scripts/smoke.sh`, call `news_mark_all_read` for the feed-with-ceiling and the `all` steps, add one `news_mark_read` call with `all` that expects the new error, and check `destructiveHint` of `files_sharing_share`, `files_sharing_update_share` and `news_mark_all_read` in `tools/list`
  - tdd: no — the smoke stack runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.2 Add the destructive rule to the "Annotations" bullet of `docs/writing-a-provider.md`; add `news_mark_all_read` to the News row of `README.md`; add an Unreleased entry to `CHANGELOG.md` naming the grant changes (`files_sharing` share and update now need `delete`; bulk marking needs `delete` on `news`)
  - tdd: no — docs
  - Acceptance: docs match the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate tighten-sharing-and-overwrite-hints --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
