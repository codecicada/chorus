# Tasks

## 1. Size error

- [x] 1.1 Assert the exact size error text in `tests/Unit/Providers/Files/FilesToolProviderTest.php`, then change the `sprintf` in `read()` of `lib/Providers/Files/FilesToolProvider.php` to `The file has %d bytes. This tool reads at most %d bytes.`; verify with `composer test:unit -- --filter ErrorText`
  - tdd: yes — the exact text is the behaviour under change
  - red: `composer test:unit -- --filter ErrorText` → `+'The file has 1048577 bytes. files_read reads at most 1048576 bytes.'`
  - Acceptance: a 1048577-byte file gives `The file has 1048577 bytes. This tool reads at most 1048576 bytes.`; the content is not read

## 2. Path errors

- [x] 2.1 Assert that a NUL byte in `path` gives `path must not contain a NUL byte` in `tests/Unit/Providers/Files/FilesToolProviderTest.php`, then split the check in `path()` of `lib/Providers/Files/FilesToolProvider.php`; verify with `composer test:unit -- --filter ErrorText`
  - tdd: yes — the new text is the behaviour under change
  - red: `composer test:unit -- --filter ErrorText` → `Failed asserting that exception message 'path must be a string' contains 'path must not contain a NUL byte'.`
  - Acceptance: `a\0b` gives `path must not contain a NUL byte`; no file is accessed
- [x] 2.2 Assert that a non-string `path` still gives `path must be a string` in `tests/Unit/Providers/Files/FilesToolProviderTest.php`; verify with `composer test:unit -- --filter ErrorText`
  - tdd: no — pins existing behaviour that 2.1 must keep; it passes before and after
  - Acceptance: `3` and a missing `path` give `path must be a string`

## 3. Integration

- [x] 3.1 Run `composer lint` and `composer test:unit`; run `scripts/smoke.sh` against Nextcloud and call `files_read` with path `a\u0000b` through `tools/call`
  - tdd: no — regression and end-to-end check
  - Acceptance: lint and all unit tests pass; smoke passes; the client gets `path must not contain a NUL byte` with `isError: true`
  - evidence (Nextcloud 35): `OK (58 tests, 135 assertions)`; `All smoke checks passed.`; `tools/call` results:
    - `files_read` path `a\u0000b` → `{"content":[{"type":"text","text":"path must not contain a NUL byte"}],"isError":true}`
    - `files_list` path `3` → `{"content":[{"type":"text","text":"path must be a string"}],"isError":true}`
    - `files_read` of a 1048577-byte file → `{"content":[{"type":"text","text":"The file has 1048577 bytes. This tool reads at most 1048576 bytes."}],"isError":true}`
- [x] 3.2 Delete `todo/fix-files-error-messages.md`; verify with `test ! -e todo/fix-files-error-messages.md`
  - tdd: no — removes the consumed brief
  - Acceptance: the brief is gone in the same pull request

## Workflow follow-up

- Open the PR against `main`.
- Archive after CI is green on the PR head, then verify `openspec/specs/files-provider/spec.md` holds both new texts.
- Merge only when a human asks.
