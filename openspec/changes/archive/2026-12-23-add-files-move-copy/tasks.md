# Tasks

## 1. Provider

- [x] 1.1 Cover in a new `tests/Unit/Providers/Files/FilesMoveCopyTest.php`, and in the hint lists of `tests/Unit/Tools/BundledHintsTest.php` and `tests/Unit/Providers/Files/FilesToolProviderTest.php`: move and copy to the full new path, an existing target, a missing source or parent, the top folder, `..` and backslashes, a folder into itself by path and through another share, and a file, a shared folder and a nested share with download disabled. Then add `lib/Providers/Files/FileMover.php` and the two tools to `lib/Providers/Files/FilesToolProvider.php`; verify with `./scripts/dev.sh composer test:unit`
  - tdd: yes — new tools
  - red: `composer test:unit -- --filter 'FilesMoveCopyTest|BundledHintsTest|testPublishesTheFileTools'` → `Tests: 36, Assertions: 29, Errors: 26, Failures: 10.` (`InvalidToolArgumentException: path must be a string`: no such tools yet)
  - Acceptance: every scenario of the delta except the PDF's bytes passes at unit level, and the existing Files tests still pass
- [x] 1.2 Cover in `tests/Unit/Providers/Files/FilesMoveCopyTest.php` what a real Nextcloud and the review showed: a read-only target folder, a rename without create permission, a forbidden name, a copy of a folder that holds a share, an incomplete copy, a locked file and a source that disappears. Then add the checks to `lib/Providers/Files/FileMover.php`; verify with `./scripts/dev.sh composer test:unit`
  - tdd: yes — checks that Nextcloud makes in WebDAV only
  - red: `composer test:unit -- --filter FilesMoveCopyTest` → `Tests: 49, Assertions: 172, Errors: 7, Failures: 6.` (`testRefusesATargetFolderTheUserMayNotCreateIn` among them)
  - Acceptance: the thirteen failing cases pass

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, after the missing parent folder checks: a PDF keeps its checksum through a move and a folder copy; existing target, top folder, folder into itself and missing parent are refused; as the second user, with `shareapi_allow_view_without_download` off, a view-only file, a view-only folder, a file in it and an own folder that holds one are refused, and so is a read-only target; verify with `./scripts/smoke.sh`
  - tdd: no — integration through Nextcloud's file and share services
  - Acceptance: every new smoke check passes
- [x] 2.2 Docs: README tools table, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the README lists eight Files tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
