# Tasks

## 1. Reader

- [x] 1.1 In `tests/Unit/Providers/Files/Documents/`, add `TestDocuments.php` (builds the six formats in memory) and `DocumentReaderTest.php`: text, tables, sheets, dates, slides, parts, each limit, a DOCTYPE, each kind of unreadable file, a share that withholds content, and no temporary file left behind. Then add the reader in `lib/Providers/Files/Documents/`; verify with `./scripts/dev.sh composer test:unit -- --filter DocumentReaderTest`
  - tdd: yes — new behaviour
  - red: `composer test:unit -- --filter 'DocumentReaderTest|BundledHintsTest|testPublishesTheFileTools'` → `Tests: 67, Assertions: 19, Errors: 59, Failures: 8.` (`Class "OCA\Chorus\Providers\Files\Documents\DocumentReader" not found`)
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.2 Take out each guard of 1.1 on its own and see its test fail: DOCTYPE, depth, nodes, attributes, entries, unpacked bytes, checksum, early end of the XML, share check, clean-up, libxml errors, file size, columns, rows, row length, text, `Fallback`, UTF-8 cut
  - tdd: no — checks the tests of 1.1
  - Acceptance: each guard has at least one test that fails without it
- [x] 1.3 In `lib/Providers/Files/FilesToolProvider.php`, publish `read_document` after `read` and make `assertCanSeeContent()` public; add the tool to `tests/Unit/Tools/BundledHintsTest.php` and `tests/Unit/Providers/Files/FilesToolProviderTest.php`; verify with `./scripts/dev.sh composer test:unit`
  - tdd: yes — new tool
  - red: the run of 1.1, which includes `testBundledToolsKeepTheirHints` and `testPublishesTheFileToolsAndSearchWithHonestHints`
  - Acceptance: `files_read_document` is `[true, false, false, false]` and untrusted `*`; no other tool changes

- [x] 1.4 Fix what the code review of 1.1 found, tests first: elements with many attributes and nested namespaces (`MarkupGuard.php`), limits inside skipped elements, a large manifest, slide sections, footers on slides, a second `workbookPr`, empty formula results, `xmlns:r` taken for a cell reference, repeated cells in ODT tables, drawings over ODS cells
  - tdd: yes — bugs
  - red: `composer test:unit -- --filter DocumentReaderTest` → `Tests: 78, Assertions: 455, Failures: 16.`
  - Acceptance: every case has a test, and 40,000 attributes are refused at once

## 2. Integration and docs

- [x] 2.1 In `scripts/smoke.sh`, after the missing parent folder checks: a DOCX, a damaged one, an external entity and a ZIP bomb; verify with `./scripts/smoke.sh`
  - tdd: no — integration through WebDAV and Nextcloud's file API
  - Acceptance: every new smoke check passes
- [x] 2.2 Docs: README tools table, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: both name `files_read_document`

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
