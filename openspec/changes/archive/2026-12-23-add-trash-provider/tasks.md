# Tasks

## 1. Provider

- [x] 1.1 Stubs: add `tests/stubs/OCA/Files_Trashbin/Trash/ITrashItem.php` (`getOriginalLocation`, `getDeletedTime`) and `ITrashManager.php` (`listTrashRoot`, `restoreItem`) with Nextcloud 34.0.6's signatures, loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding, exercised by 1.2
  - Acceptance: lint passes; each stub names the Nextcloud version in its class comment
- [x] 1.2 Add `tests/Unit/Providers/Trash/TrashToolProviderTest.php` for: the two tools, hints, grant levels and untrusted fields; the list (fields, user's zone, empty, limit, name filter); restore (landing path, other name and folder, id not in the trash, trash path refused, silent failure, item found nowhere, Nextcloud's refusals, an error after the move). Then add `lib/Providers/Trash/TrashToolProvider.php`; verify with `composer test:unit -- --filter TrashToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter "TrashToolProviderTest|Bundled"` → `Error: Class "OCA\Chorus\Providers\Trash\TrashToolProvider" not found`; after the review, the error after the move → `RuntimeException: a listener failed`, and an id sent as `42.0` → `InvalidToolArgumentException: id must be an integer`
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'files_trashbin' => TrashToolProvider::class` after `files` in `lib/Tools/BundledProviders.php`, its test and the two hints in `tests/Unit/Tools/BundledHintsTest.php`; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter "TrashToolProviderTest|Bundled"` → `-    'files_trashbin' => 'OCA\Chorus\Providers\Trash\TrashToolProvider',`
  - Acceptance: the only line outside `lib/Providers/Trash/` that the provider adds

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, after "Search and tags": delete a file with `files_delete`, list it, restore it and read it back; refuse the same id again; restore to a taken name without an overwrite; restore after the original folder is gone; undo the grant and the files in `cleanup()`; call `files_trashbin_list` in the OAuth loop; verify with `./scripts/smoke.sh`
  - tdd: no — integration through the real Deleted files app
  - Also checked by hand on Nextcloud 35: a deleted folder comes back with its content, and a restore works for a client signed in with an OAuth token
  - Acceptance: every new smoke check passes
- [x] 2.2 Docs: README tools table, `MAINTAINERS.md`, `.github/CODEOWNERS`, CHANGELOG `Unreleased`, store description in `appinfo/info.xml`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
