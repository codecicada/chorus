# Tasks

## 1. Files

- [x] 1.1 In `tests/Unit/Providers/Files/FilesToolProviderTest.php`, test `files_delete` on an item inside a share without download, on that share itself and on an item in a share with download; then make `lib/Providers/Files/FilesToolProvider.php` refuse the first with `FileMover::isWithheld()`. Verify: `./scripts/dev.sh composer test:unit -- --filter FilesToolProviderTest`
  - tdd: yes — the narrow case must be refused and its two neighbours must not
  - red: `./scripts/dev.sh composer test:unit -- --filter 'FilesToolProviderTest|NotesToolProviderTest'` → `OCP\Files\Node::delete() was not expected to be called.`
  - Acceptance: the three `files-provider` scenarios match passing tests, and the refused item's `delete()` is never called

## 2. Notes

- [x] 2.1 In `tests/Unit/Providers/Notes/NotesToolProviderTest.php`, test `notes_delete` on a note inside such a share and on a note that is the share itself; then make `lib/Providers/Notes/NotesToolProvider.php` refuse the first. Verify: `./scripts/dev.sh composer test:unit -- --filter NotesToolProviderTest`
  - tdd: yes — same reason as 1.1
  - red: `./scripts/dev.sh composer test:unit -- --filter 'FilesToolProviderTest|NotesToolProviderTest'` → `OCA\Notes\Service\NotesService::delete('alice', 12): void was not expected to be called.`
  - Acceptance: the new `notes-provider` scenario matches a passing test, and the Notes app's `delete()` is never called for it

## 3. End to end and docs

- [x] 3.1 In `scripts/smoke.sh`, in the move and copy checks, refuse a delete inside the view-only share and leave the share itself. Verify: run it against Nextcloud 35
  - tdd: no — the unit tests cover the rule; this checks it against real shares
  - Acceptance: the new `ok` line prints, and the owner still has the files
- [x] 3.2 Add a line under Unreleased in `CHANGELOG.md`
  - tdd: no — docs only
  - Acceptance: the line names both tools

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
