# Tasks

## 1. Contract

- [x] 1.1 Add `openWorld` and `untrusted` to `lib/Provider/ToolDefinition.php`; in `lib/Tools/ToolRegistry.php` publish `openWorldHint`, append the untrusted sentence to the description, add `_meta`, drop a tool with an invalid `untrusted` list, and add the notice block to successful results
  - tdd: yes — new `ToolRegistryTest` cases for each `provider-contract` scenario fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|CapabilitiesTest|McpServerTest'` → `ToolRegistryTest::testOpenWorldIsPublished` Error: Unknown named parameter $openWorld
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolDefinitionTest|McpServerTest'`
  - Acceptance: every scenario of "ToolDefinition", "Hints map to MCP annotations", "Untrusted fields are marked" and "Invalid untrusted lists are dropped" matches a passing test
- [x] 1.2 Raise `Contract::VERSION` to `0.6.0` in `lib/Provider/Contract.php`, and add the untrusted sentence to the server `instructions` in `lib/Mcp/McpServer.php`
  - tdd: yes — the capabilities and `initialize` tests fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|CapabilitiesTest|McpServerTest'` → `CapabilitiesTest::testAdvertisesTheProviderContractVersion` Failed asserting that two strings are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'Capabilities|McpServerTest'`
  - Acceptance: `chorus.providerContract` is `0.6.0`; `instructions` contains `untrusted`

## 2. Bundled providers

- [x] 2.1 Set `untrusted` on every tool in `lib/Providers/*/` whose result can hold text by others (Talk, News, Calendar, Deck, Shares, Files, Notes, Collectives, Whiteboard, Contacts, SystemTags), and `openWorld` on `news_add_feed`, `calendar_update_event`, `calendar_delete_event`, `calendar_update_task`, `calendar_delete_task`, `spreed_send_message`, `spreed_edit_message`, `spreed_delete_message`, `files_sharing_share`, `files_sharing_update_share`, `deck_add_comment`, `deck_update_comment`, `deck_assign_user`, `collectives_create_page` and `collectives_update_page`; say in the calendar update and delete descriptions that attendees or the organiser may get mail
  - tdd: yes — each provider's hint test asserts `openWorld` and `untrusted` and fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter testMarksUntrustedFieldsAndOpenWorldTools` (provider changes held back) → `TalkToolProviderTest::testMarksUntrustedFieldsAndOpenWorldTools` Failed asserting that two arrays are identical.
  - Verify: `./scripts/dev.sh composer test:unit`
  - Acceptance: the `security-model` scenarios match passing tests; every listed field exists in the provider's result

## 3. Smoke, docs and changelog

- [x] 3.1 In `scripts/smoke.sh`, check `openWorldHint` of `news_add_feed` and `spreed_send_message`, the `_meta` of `news_read_item`, the notice block of a `news_read_item` result, and `untrusted` in the `initialize` instructions
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.2 Document `openWorld` and `untrusted` in `docs/writing-a-provider.md` (the ToolDefinition table and the Annotations bullet), and add an Unreleased entry to `CHANGELOG.md` (contract 0.6.0, additive)
  - tdd: no — docs
  - Acceptance: docs match the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate mark-untrusted-content --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
