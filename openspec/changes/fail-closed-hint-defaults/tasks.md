# Tasks

## 1. Pin the bundled hints

- [x] 1.1 Add `tests/Unit/Tools/BundledHintsTest.php`: the `[readOnly, destructive, idempotent, openWorld]` table of every bundled tool, generated from `main`
  - tdd: no — a characterisation test; it passes on `main` and must keep passing
  - Verify: `./scripts/dev.sh composer test:unit -- --filter BundledHintsTest`
  - Acceptance: 73 tools listed; passes before any other change

## 2. Contract

- [x] 2.1 In `lib/Provider/ToolDefinition.php`, make `destructive` and `openWorld` `?bool = null`, resolved to `!readOnly`; keep the public properties `bool`
  - tdd: yes — new `ToolRegistryTest` and `LevelTest` cases for "Hints default to false", "Write tool without hints", "Explicit hints win", "A write tool without hints" and "Tool without hints" fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|LevelTest|CapabilitiesTest'` → `ToolRegistryTest::testAWriteToolWithoutHintsIsDestructiveAndOpenWorld` Failed asserting that false is true.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|LevelTest'`
  - Acceptance: every scenario of "ToolDefinition", "Hints map to MCP annotations" and "Hints set the grant level" matches a passing test
- [x] 2.2 Raise `Contract::VERSION` to `0.7.0` in `lib/Provider/Contract.php`
  - tdd: yes — `CapabilitiesTest::testAdvertisesTheProviderContractVersion` fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|LevelTest|CapabilitiesTest'` → `CapabilitiesTest::testAdvertisesTheProviderContractVersion` Failed asserting that two strings are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter CapabilitiesTest`
  - Acceptance: `chorus.providerContract` is `0.7.0`

## 3. Bundled providers

- [x] 3.1 State `destructive: false` and `openWorld: false` on every bundled write tool in `lib/Providers/*/*ToolProvider.php` that means them
  - tdd: yes — `BundledHintsTest` fails after 2.1 until the providers state their hints
  - red: `./scripts/dev.sh composer test:unit` (after 2.1, providers unchanged) → `BundledHintsTest::testBundledToolsKeepTheirHints` Failed asserting that two arrays are identical.
  - Verify: `./scripts/dev.sh composer test:unit`
  - Acceptance: `BundledHintsTest` and every provider hint test pass unchanged

## 4. Docs and changelog

- [x] 4.1 Update `docs/writing-a-provider.md` (contract version, `ToolDefinition` row, Annotations bullet, the example's hints) and add an Unreleased entry to `CHANGELOG.md` (contract 0.7.0, breaking: write tools without hints move to `delete`)
  - tdd: no — docs
  - Acceptance: docs match the delta specs
- [x] 4.2 Run `./scripts/dev.sh composer lint`, the whole unit suite, `openspec validate fail-closed-hint-defaults --strict` and the smoke test
  - tdd: no — checks
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: all pass; `tools/list` annotations match `main`

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
