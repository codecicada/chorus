# Tasks

## 1. Provider

- [x] 1.1 Add stubs under `tests/stubs/OCA/News/` for the News 29.0.0 classes the provider calls (`Service\ItemServiceV2`, `Service\FeedServiceV2`, `Service\FolderServiceV2`, `Service\Exceptions\ServiceNotFoundException`, `Db\Item`, `Db\Feed`, `Db\Folder`, `Db\ListType`), loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding; each stub names the News version it copies
  - Acceptance: PHPUnit can mock the three services and the three entities
- [x] 1.2 Add `tests/Unit/Providers/News/NewsToolProviderTest.php` for: the six tool names, hints and schemas; list feeds (folders, feeds, root folder `null`, newest id or `null`); item fields (plain text, excerpt length, `published` in the user's zone); list items (feed, folder, starred, unread and all, `before`, limit, the two combination errors); mark read (item ids, feed, folder, all, default and given ceiling, exactly-one error, no items); mark unread and set starred; unknown ids (item, feed, folder) and no change when one id in `itemIds` is unknown. Then add `lib/Providers/News/NewsToolProvider.php`; verify with `composer test:unit -- --filter NewsToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter NewsToolProviderTest` → `Error: Class "OCA\Chorus\Providers\News\NewsToolProvider" not found`. Mutating the starred filter, the check-every-id-first loop and the block-tag spacing each failed a test (the last after the test body lost its newline between paragraphs)
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'news' => NewsToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/News/` that the provider adds

## 2. Integration

- [x] 2.1 Install News in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` on 34 and 35
  - tdd: no — environment setup
  - Acceptance: News is enabled on Nextcloud 34 and 35 in both setups
- [x] 2.2 In `scripts/smoke.sh`, grant `write` on `news`; upload a two-item RSS file, share it by public link, let Nextcloud fetch local addresses for the test (restoring `allow_local_remote_servers` afterwards), and subscribe to it through News's API (the tools do not subscribe); list feeds, list unread items, read an item as plain text, mark one read, page back with `before`, star and list starred, mark unread, mark all read with a ceiling, check an unknown item; remove the feed, share and file in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real News app
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
