# Tasks

## 1. Verify Nextcloud behaviour

- [x] 1.1 Probe `/index.php/apps/chorus/mcp` with curl on Nextcloud 34 and 35 (`docker compose up`, port 8085): unauthenticated POST with `Accept: application/json`, with `Accept: text/html`, with an untrusted `Origin`; signed-in POST with an untrusted `Origin`; record status and body in `design.md`
  - tdd: no — observation of Nextcloud, no code
  - Acceptance: each of the four outcomes is recorded per version in `design.md`
- [x] 1.2 Add an "Endpoint error responses" block to `scripts/smoke.sh` that asserts the four outcomes from 1.1 and the `initialize` exemption; verify with `NC_URL=http://localhost:8085 ./scripts/smoke.sh` on Nextcloud 34 and 35
  - tdd: no — the smoke check needs a running Nextcloud; the `initialize` check is red until 2.2 lands
  - Acceptance: the block passes on both versions; it uses the script's `fail`/`echo "ok   ..."` style

## 2. initialize exemption

- [x] 2.1 Add `tests/Unit/Controller/McpControllerInitializeTest.php`: `initialize` with `MCP-Protocol-Version: 2024-11-05` negotiates `2025-11-25`; `ping` and an `initialize` notification (no `id`) with it get 400 `-32600`; Origin runs first; a non-JSON body gets 400 `-32700` with or without the header
  - tdd: yes — the exemption is new behaviour the test pins
  - Acceptance: the `initialize` and parse-error-with-header tests fail before 2.2
  - red: `vendor/bin/phpunit --filter McpControllerInitializeTest` → `testInitializeIgnoresAnUnsupportedVersionHeaderAndNegotiates: Failed asserting that 400 is identical to 200.`
- [x] 2.2 In `lib/Controller/McpController.php` move the version header check after the body parse and skip it when `method` is `initialize`; keep the Origin check first and the `Not signed in` branch; verify with `composer test:unit` and `composer lint`
  - tdd: yes — makes 2.1 pass
  - Acceptance: all unit tests pass; Origin is still checked before anything else
  - red: `NC_URL=http://localhost:8085 ./scripts/smoke.sh` (Nextcloud 35, controller at HEAD) → `FAIL: initialize with an unsupported MCP-Protocol-Version returned 400, expected 200`

## 3. Spec

- [x] 3.1 Write `specs/mcp-endpoint/spec.md` with `MODIFIED` "Signed-in users only", "Origin check" and "MCP-Protocol-Version header", carrying every existing scenario; verify with `openspec validate align-mcp-endpoint-error-responses --strict`
  - tdd: no — spec text
  - Acceptance: validate passes; scenarios state the verified Nextcloud behaviour

## Workflow follow-up

- Open the PR; delete `todo/align-mcp-endpoint-error-responses.md` in it.
- Archive after CI is green on the PR head. Merge only when a human asks.
