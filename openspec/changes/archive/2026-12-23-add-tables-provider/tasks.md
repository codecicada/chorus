# Tasks

## 1. Provider

- [x] 1.1 Stubs: add Tables 2.5.0's `TableService`, `ViewService`, `ColumnService`, `RowService`, `PermissionsService`, `Table`, `View`, `Column`, `Row2`, `RowDataInput`, `ViewColumnInformation` and four errors in `tests/stubs/OCA/Tables/`, wired in `tests/bootstrap.php`; verify with `./scripts/dev.sh composer lint`
  - tdd: no — test scaffolding, exercised by 1.2
  - Acceptance: lint passes; each stub names Tables 2.5.0 in its class comment
- [x] 1.2 In `tests/Unit/Providers/Tables/TablesToolProviderTest.php` cover the tools with mocked services; add `TablesToolProvider`, `RowColumns` and `CellValues` in `lib/Providers/Tables/`; verify with `./scripts/dev.sh composer test:unit -- --filter TablesToolProviderTest`
  - tdd: yes — new tools
  - red: `composer test:unit -- --filter "TablesToolProviderTest|BundledProvidersTest|BundledHintsTest"` → `Error: Class "OCA\Chorus\Providers\Tables\TablesToolProvider" not found` (`Tests: 82, Assertions: 11, Errors: 80.`). The code was drafted before the tests; for this run it was moved out of `lib/`. Twelve checks were then disabled one at a time (right, row, tutorial, read-only column, page bytes, kept value, next page, hidden table id, author and dates, title key, ambiguous title, federated), and each made at least one test fail
  - Acceptance: the tests pass
- [x] 1.3 List `tables` after `collectives` in `lib/Tools/BundledProviders.php`, `tests/Unit/Tools/BundledProvidersTest.php` and `tests/Unit/Tools/BundledHintsTest.php`; verify with `./scripts/dev.sh composer test:unit`
  - tdd: no — a list entry; the tests that pin the list and the hints were updated together with it, so only `BundledHintsTest` was seen failing (in the run of 1.2)
  - Acceptance: the whole unit suite passes
- [x] 1.4 From review: leave out a view the user cannot read, leave a null out of a new row, and store a user's id as Nextcloud spells it, in `lib/Providers/Tables/`; verify as in 1.2
  - tdd: yes — behaviour fixes
  - red: `composer test:unit -- --filter TablesToolProviderTest` → `Tests: 88, Assertions: 822, Errors: 3, Failures: 3.` (`testListTablesLeavesOutAViewTheUserCannotRead`, `testCreateRowLeavesOutNulls`, `user in another letter case`)
  - Acceptance: the new tests pass

## 2. Integration and docs

- [x] 2.1 Install Tables in `docker/hooks/post-installation/10-enable-chorus.sh` and `scripts/smoke-package.sh`, and wait for it in the `docker-compose.yml` healthcheck; verify with `docker compose up -d --wait`
  - tdd: no — environment
  - Acceptance: the container is healthy and `occ app:list` shows `tables` (2.5.0 on Nextcloud 35.0.3); the package check runs in CI only
- [x] 2.2 `scripts/smoke.sh`: a Tables section after Collectives (no tutorial table, a value of every type written, emptied and read, paging, refusals, a second user with only a view, read-only and with write), cleanup, and in the OAuth part one Tables call and a delete through a view; verify with `./scripts/smoke.sh`
  - tdd: no — integration through Tables' services and database
  - Acceptance: every smoke check passes (run on Nextcloud 35.0.3; 34 runs in CI)
- [x] 2.3 Docs: README tools table, CHANGELOG `Unreleased`, `MAINTAINERS.md`, `.github/CODEOWNERS`, the store description in `appinfo/info.xml`
  - tdd: no — docs
  - Acceptance: the README lists the six tools after Collectives

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- Recheck the provider against Tables 3.0.0 when it is released.
