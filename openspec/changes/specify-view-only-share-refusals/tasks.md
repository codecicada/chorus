# Tasks

## 1. Check the delta against the shipped code

- [x] 1.1 Notes: confirm `NotesToolProvider::read` and `::update` call `assertCanSeeContent` (update before `write`), and that `testANoteInAShareWhoseContentTheUserMayNotSeeIsRefused` in `tests/Unit/Providers/Notes/NotesToolProviderTest.php` asserts `Not permitted: note 9` for both tools with no content read or written; verify with `./scripts/dev.sh composer test:unit -- --filter NotesToolProviderTest`
  - tdd: no — the behaviour shipped in 0.17.3; this task checks the spec against it
  - Acceptance: both `notes-provider` scenarios added by the delta match a passing test
- [x] 1.2 Whiteboard: confirm `WhiteboardToolProvider::board` calls `assertCanSeeContent`, `callTool` maps `NotPermittedException` to `Not permitted: /<path>`, and `testABoardInAShareWhoseContentTheUserMayNotSeeIsRefused` asserts it for `read` and `add_elements` with no `putContent`; verify with `./scripts/dev.sh composer test:unit -- --filter WhiteboardToolProviderTest`
  - tdd: no — shipped behaviour
  - Acceptance: the `whiteboard-provider` scenario matches a passing test
- [x] 1.3 Files and security model: confirm `FilesToolProvider::read` calls `assertCanSeeContent`, and `testReadRefusesAShareWhoseContentTheUserMayNotSee` and `testReadsAShareWhoseContentTheUserMaySee` in `tests/Unit/Providers/Files/FilesToolProviderTest.php` cover both `security-model` scenarios; verify with `./scripts/dev.sh composer test:unit -- --filter FilesToolProviderTest`
  - tdd: no — shipped behaviour
  - Acceptance: the `files-provider` scenario and both `security-model` scenarios match passing tests
- [x] 1.4 Run `openspec validate specify-view-only-share-refusals --strict`
  - tdd: no — validation
  - Acceptance: the change is valid

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
