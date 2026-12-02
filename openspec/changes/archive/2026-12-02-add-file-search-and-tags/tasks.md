# Tasks

## 1. Search

- [x] 1.1 Add `tests/Unit/Providers/Files/FilesSearchTest.php` for: the tool and its hint, and that the five file tools keep theirs; the query built (an `AND` of the given criteria with the right fields, types and values, `%` and `_` escaped, a mimetype group as `like`, dates in the user's zone, the tag by name, order by `mtime` descending, the limit, the user); the folder searched (`path` or home); result fields and relative paths; the no-criterion, bad-date, bad-limit and not-found errors. Then add `lib/Providers/Files/Search/` and `files_search` in `FilesToolProvider.php`; verify with `composer test:unit -- --filter 'FilesSearchTest|FilesToolProviderTest'`
  - tdd: yes — a new tool and messages
  - red: the tests were written after the code, against a probe on Nextcloud 35 that showed core needs the operators' `__toString()`; instead, removing the name escaping, turning `lt` into `lte` and dropping the tag criterion each failed a test (`composer test:unit -- --filter FilesSearchTest`)
  - Acceptance: every search scenario of the delta passes at unit level, and the Files tests still pass

## 2. Tags

- [x] 2.1 Add `tests/Unit/Providers/SystemTags/SystemTagsToolProviderTest.php` for: the three tools and hints; list (visible only, `assignable`, tags of a path); tag and untag (by name, not found, not visible, not assignable, no update permission, `create` with and without permission, idempotent untag, the file's tags returned). Then add `lib/Providers/SystemTags/SystemTagsToolProvider.php`; verify with `composer test:unit -- --filter SystemTagsToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter SystemTagsToolProviderTest` → `Error: Class "OCA\Chorus\Providers\SystemTags\SystemTagsToolProvider" not found`. Removing the update-permission check, the assign check or the visibility filter each failed a test
  - Acceptance: every tags scenario of the delta passes at unit level
- [x] 2.2 Add `'systemtags' => SystemTagsToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside the two provider folders that the change adds

## 3. Integration

- [x] 3.1 In `scripts/smoke.sh`, grant `write` on `systemtags`; create a folder with three files over WebDAV; search by name, by name and type, by date and with a limit; create a tag with `systemtags_tag` and `create`, list it, search by it, untag and search again; refuse a missing tag and an empty search; delete the folder and the tag (admin API) in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real file cache and tag manager
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 3.2 Docs: README provider table (search under Files, the tags provider), MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the ownership files name `lib/Providers/SystemTags`

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
