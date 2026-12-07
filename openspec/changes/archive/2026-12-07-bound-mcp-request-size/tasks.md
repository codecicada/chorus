# Tasks

## 1. Endpoint

- [x] 1.1 In `lib/Controller/McpController.php`, read at most 8388609 bytes of `php://input` with `stream_get_contents`, after the Origin check and before `json_decode`, and answer a body over 8388608 bytes with HTTP 413 `-32600` `Request too large` through `jsonRpcError`
  - tdd: yes — new `McpControllerTest` cases for each "Request size" scenario fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter McpControllerTest` → `McpControllerTest::testAnOversizedBodyIsNotReadPastTheLimit` Failed asserting that 16777216 is equal to 8396801 or is less than 8396801.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter McpControllerTest`
  - Acceptance: a body of 8388609 bytes gets 413 with the exact error body; a valid request of 8388608 bytes is served; a refused sign-in wins over the size check

## 2. Tool inputs

- [x] 2.1 Add `maxLength` 1048576 to `files_write.content` in `lib/Providers/Files/FilesToolProvider.php`
  - tdd: yes — a `FilesToolProviderTest` schema case fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'FilesToolProviderTest|NotesToolProviderTest|WhiteboardToolProviderTest'` → `FilesToolProviderTest::testWriteContentIsAtMost1048576Characters` Failed asserting that null is identical to 'content must be at most 1048576 characters long'.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter FilesToolProviderTest`
  - Acceptance: the published schema has the bound; content of 1048577 characters fails `SchemaValidator` with `content must be at most 1048576 characters long`
- [x] 2.2 Add `maxLength` 255 to Notes `title` and `category` and 1048576 to `content`, for `notes_create` and `notes_update`, in `lib/Providers/Notes/NotesToolProvider.php`
  - tdd: yes — a `NotesToolProviderTest` schema case fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'FilesToolProviderTest|NotesToolProviderTest|WhiteboardToolProviderTest'` → `NotesToolProviderTest::testWritesBoundTitleCategoryAndContent with data set #1` Failed asserting that null is identical to 'title must be at most 255 characters long'.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter NotesToolProviderTest`
  - Acceptance: both schemas carry the bounds; the scenario values fail `SchemaValidator` with the specified messages
- [x] 2.3 Add `maxLength` 4096 to element `text` in `lib/Providers/Whiteboard/WhiteboardToolProvider.php`
  - tdd: yes — a `WhiteboardToolProviderTest` schema case fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'FilesToolProviderTest|NotesToolProviderTest|WhiteboardToolProviderTest'` → `WhiteboardToolProviderTest::testElementTextIsAtMost4096Characters` Failed asserting that null is identical to 'elements[0].text must be at most 4096 characters long'.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter WhiteboardToolProviderTest`
  - Acceptance: text of 4097 characters fails `SchemaValidator` with `elements[0].text must be at most 4096 characters long`

## 3. Smoke and changelog

- [x] 3.1 In `scripts/smoke.sh`, check that a signed-in body over 8 MiB gets 413 with the JSON-RPC error, and that `files_write` with 1048577 characters is a tool error
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.2 Add an Unreleased Security entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: the entry matches the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate bound-mcp-request-size --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
