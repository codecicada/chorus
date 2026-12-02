# Tasks

## 1. Endpoint

- [ ] 1.1 In `tests/Unit/Mcp/McpServerTest.php`, add a test that `initialize` with `2026-07-28` gets `2025-11-25`, and extend `testUnknownMethod` to `resources/list`, `resources/read`, `prompts/list` and `prompts/get` (each `-32601` with the request's `id`); verify with `composer test:unit -- --filter McpServerTest`
  - tdd: no — the decision keeps existing behaviour; the tests pin it, and must pass unchanged
  - Acceptance: the new scenarios of both deltas pass at unit level with no change to `lib/`
- [ ] 1.2 Replace the doc comment of `lib/Mcp/McpServer.php`: the handler is Chorus's own, providers publish tools only, and the move to `mcp/sdk` is revisited at its 1.0 or when a requirement needs resources, prompts, server requests or protocol `2026-07-28`; verify with `composer lint`
  - tdd: no — a comment
  - Acceptance: the comment names the archived change, not an open decision

## 2. Integration and docs

- [ ] 2.1 In `scripts/smoke.sh`, after `ok   initialize`: `initialize` with `2026-07-28` negotiates `2025-11-25`, and `resources/list` and `prompts/list` get `-32601`; verify with `./scripts/smoke.sh` on 34 and 35
  - tdd: no — integration through the real endpoint
  - Acceptance: the new smoke checks pass on Nextcloud 34 and 35
- [ ] 2.2 Docs: a "Tools only" line in `docs/writing-a-provider.md` (the contract has no resources or prompts; expose an object through a read tool), CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the guide states the requirement where provider authors read

## Workflow follow-up

- Open the pull request; on verified green, archive the change (which removes
  `todo/decide-mcp-sdk-adoption.md`), then merge on explicit request.
