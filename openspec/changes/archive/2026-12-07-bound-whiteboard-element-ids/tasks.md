# Tasks

## 1. Tool inputs

- [x] 1.1 Add `maxLength` 255 to element `id`, `from` and `to` in `lib/Providers/Whiteboard/WhiteboardToolProvider.php`
  - tdd: yes — a `WhiteboardToolProviderTest` schema case fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter WhiteboardToolProviderTest` → `WhiteboardToolProviderTest::testElementIdsAreAtMost255Characters with data set "id"` Failed asserting that null is identical to 'elements[0].id must be at most 255 characters long'.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter WhiteboardToolProviderTest`
  - Acceptance: for both tools, 255 characters pass `SchemaValidator`; 256 fail with `elements[0].<field> must be at most 255 characters long`

## 2. Smoke and changelog

- [x] 2.1 In `scripts/smoke.sh`, check that `whiteboard_add_elements` with a 256-character `id` is a tool error with that message
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 2.2 Add an Unreleased Security entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: the entry matches the delta spec
- [x] 2.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate bound-whiteboard-element-ids --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
