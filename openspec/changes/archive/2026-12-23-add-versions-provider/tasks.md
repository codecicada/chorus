# Tasks

## 1. Provider

- [x] 1.1 Add stubs under `tests/stubs/OCA/Files_Versions/Versions/` (`IVersion`, `IMetadataVersion`, `IVersionBackend`, `IVersionManager`), loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding, exercised by 1.2
  - Acceptance: lint passes; each stub names the Nextcloud versions it matches
- [x] 1.2 Add `tests/Unit/Providers/Versions/VersionsToolProviderTest.php` for: tools and hints; list (order, fields, no metadata); restore (result, replaced revision kept or not, text revision); refusals (unknown and current revision, no permission, locked, failed and silent rollback, bad paths). Then add `lib/Providers/Versions/VersionsToolProvider.php`; verify with `composer test:unit -- --filter VersionsToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter VersionsToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Versions\VersionsToolProvider" not found`. Removing the current-version check, the `false` check, the ETag check or the `Forbidden` catch, or comparing revisions loosely, each failed a test
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'files_versions' => VersionsToolProvider::class` after `files` in `lib/Tools/BundledProviders.php`, with `tests/Unit/Tools/BundledProvidersTest.php` and the two hints in `tests/Unit/Tools/BundledHintsTest.php`; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter 'BundledProvidersTest|BundledHintsTest'` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line of `lib/` outside `lib/Providers/Versions/` that the provider adds, with its import

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, after the tags checks: replace a file with `files_write`, list its versions, restore the old one, undo it; refuse an unknown and the current revision; refuse a second user with a read-only share; add the provider to the OAuth loop; undo grants and the file in `cleanup()`; verify with `./scripts/smoke.sh`
  - tdd: no — integration through the real Versions app
  - Also checked by hand on Nextcloud 35.0.3: a recipient with edit rights restores a shared file; with `write` on `files_versions` the restore tool is unknown; with `files` at `none` and no grant on `files_versions` the list still answers; with the app disabled both tools are gone
  - Acceptance: every new smoke check passes
- [x] 2.2 Docs: README tools table, CHANGELOG `Unreleased`, `MAINTAINERS.md`, `.github/CODEOWNERS`, the description in `appinfo/info.xml`
  - tdd: no — docs
  - Acceptance: the ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
