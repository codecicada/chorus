# Tasks

## 1. Provider

- [x] 1.1 Add stubs under `tests/stubs/OCA/Collectives/` for the Collectives 4.8.0 classes the provider calls (`Service\CollectiveService`, `Service\PageService`, `Service\ServiceException`, `Service\NotFoundException`, `Service\NotPermittedException`, `Service\MissingDependencyException`, `Db\Collective`, `Model\PageInfo`), loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding; each stub names the Collectives version it copies
  - Acceptance: PHPUnit can mock the two services, `Collective` and `PageInfo`
- [x] 1.2 Add `tests/Unit/Providers/Collectives/CollectivesToolProviderTest.php` for: the five tool names, hints and schemas; list collectives; list pages (fields, landing page `parentId` 0, `modified` in the user's zone, title filter through `findByString`); read page (content, etag); create page (`create()` then content written, default parent the landing page found by `parentId` 0, no content); update page (edit rights checked first, stale etag refused without a write, `putContent` then `touch`); exception mapping (collective not found, page not found, not permitted, missing dependency). Then add `lib/Providers/Collectives/CollectivesToolProvider.php`; verify with `composer test:unit -- --filter CollectivesToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter CollectivesToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Collectives\CollectivesToolProvider" not found`. Removing the ETag check, the edit-permission check or the `touch()` after an update each failed a test
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'collectives' => CollectivesToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Collectives/` that the provider adds

## 2. Integration

- [x] 2.1 Install Teams (`circles`) and Collectives in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` on 34 and 35
  - tdd: no — environment setup
  - Acceptance: Collectives is enabled on Nextcloud 34 and 35 in both setups
- [x] 2.2 In `scripts/smoke.sh`, grant `delete` on `collectives`; create a collective through Collectives' OCS API (the tools do not create collectives); list it; list its pages; create a page with content; read it back; update it with its etag; refuse a stale etag; filter pages by title; check an unknown collective; trash the collective in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real Collectives app
  - Also checked by hand on Nextcloud 35 (Text 9.0.2), with the page open in the editor: an update made the editor show "The file was overwritten" and ask whether to use the remote version or keep the local one; using the remote version showed the provider's content
  - Found by the first smoke run: `create()` with parent 0 fails with not found, as it places the page in its parent's subpage order; the provider now resolves the landing page (fixed in `fix(collectives)`, with the unit test that had assumed 0)
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
