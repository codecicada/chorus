# Tasks

## 1. Record today's behaviour

- [x] 1.1 On Nextcloud 34 and 35 (`docker compose up`, port 8084), call `files_write` with path `missing/a.md` and `files_create_folder` with path `missing/b` through `curl`; record each tool result in `design.md` Context
  - tdd: no — observation of the current behaviour, no code change
  - Acceptance: `design.md` names the text and the side effect for both tools on both versions

## 2. Parent check

- [x] 2.1 Add unit tests for `files_write` with a missing parent, a parent that is a file and an existing nested parent in `tests/Unit/Providers/Files/FilesToolProviderTest.php`; then add the parent check to `write()` in `lib/Providers/Files/FilesToolProvider.php`; verify with `composer test:unit`
  - tdd: yes — new behaviour with exact error texts
  - red: `composer test:unit -- --filter testCreateRefusesAMissingParentFolder` → `OCP\Files\Folder::newFile('missing/a', 'x') was not expected to be called.`
  - Acceptance: missing parent gives `Parent folder not found: /missing`, a file parent gives `Not a folder: /notes.md`, `newFile` is never called in either case; a nested existing parent still creates the file
- [x] 2.2 Same three tests for `files_create_folder`; then the parent check in `createFolder()`; verify with `composer test:unit`
  - tdd: yes — new behaviour with exact error texts
  - red: `composer test:unit -- --filter create_folder` → `OCP\Files\Folder::newFolder('missing/a') was not expected to be called.`
  - Acceptance: same texts as 2.1; `newFolder` is never called when the parent check fails
- [x] 2.3 Add unit tests for a file higher up (`notes.md/x/a`), a deep missing parent and a parent the user may not read; then walk up to the nearest existing ancestor in `lib/Providers/Files/FilesToolProvider.php`; verify with `composer test:unit`
  - tdd: yes — found in code review; exact error texts
  - red: `composer test:unit -- --filter testCreateNamesAFileHigherUp` → `+'Parent folder not found: /notes.md/x'`
  - Acceptance: a file higher up gives `Not a folder: /notes.md`; a deep missing parent keeps `Parent folder not found: /<parent>`; a forbidden parent gives `Not permitted: /<path>`
- [x] 2.4 Run `composer lint` on the changed PHP files
  - tdd: no — style check
  - Acceptance: lint passes

## 3. Smoke

- [x] 3.1 Add a labelled block to `scripts/smoke.sh` that calls both tools with a missing parent and asserts `isError` and the exact text `Parent folder not found: /<parent>`; verify with `NC_URL=http://localhost:8084 ./scripts/smoke.sh` on Nextcloud 34 and 35
  - tdd: yes — the checks must fail against the code before 2.1 and 2.2
  - red: `NC_URL=http://localhost:8084 ./scripts/smoke.sh` (Nextcloud 34) → `FAIL: files_write into a missing folder must give 'Parent folder not found: /chorus-smoke-missing-921643'`
  - Acceptance: both checks pass on both versions; the folder is not created

## 4. Integration

- [x] 4.1 Run `openspec validate specify-missing-parent-folder --strict` and delete `todo/specify-missing-parent-folder.md`
  - tdd: no — validation and cleanup
  - Acceptance: validation passes; the brief is gone

## Workflow follow-up

- Open the PR against `main`.
- Archive after CI is green on the PR head, then verify `openspec/specs/files-provider/spec.md` holds the new requirement.
- Merge only when a human asks.
