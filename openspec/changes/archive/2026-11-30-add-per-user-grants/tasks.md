# Tasks

## 1. Levels and resolution

- [x] 1.1 Add `tests/Unit/Grants/LevelTest.php` for the four hint cases and the order `none < read < write < delete`; then add `lib/Grants/Level.php` (string enum with `forTool(ToolDefinition)` and `allows(Level)`); verify with `composer test:unit`
  - tdd: yes — new mapping from hints to levels
  - red: `composer test:unit -- --filter LevelTest` → `Error: Class "OCA\Chorus\Grants\Level" not found`
  - Acceptance: readOnly → read, readOnly+destructive → read, destructive → delete, none → write; `delete` allows `write`, `read` does not
- [x] 1.2 Add `tests/Unit/Grants/GrantResolverTest.php` for: no grant → read; app default; highest group; group beats default; user overrides groups; then add `lib/Grants/GrantStore.php` (query builder on `chorus_grants`: `forUser`, `set`, `remove`, `list`, `removeTarget`) and `lib/Grants/GrantResolver.php` (`effective(IUser, string $appId): Level`, one store query per user per request); verify with `composer test:unit`
  - tdd: yes — new resolution rule
  - red: `composer test:unit -- --filter GrantResolverTest` → `1) GrantResolverTest::testNoGrantGivesRead` (`Tests: 6, Assertions: 0, Errors: 6.`: `Grant`, `GrantStore`, `GrantResolver` missing)
  - Acceptance: the five "Effective grant" scenarios pass with a mocked store and group manager
- [x] 1.3 Add `lib/Migration/Version000200Date20261130000000.php` creating `chorus_grants` (`id`, `target_type`, `target_id` nullable, `app_id`, `level`, unique on type/id/app) and raise `appinfo/info.xml` to `0.2.0`; verify with `composer lint` and, after `docker compose up -d`, the occ commands reading and writing the table
  - tdd: no — schema; covered by the smoke test in 4.1
  - Acceptance: the migration runs on a fresh install and on upgrade from 0.1.0

## 2. Filter

- [x] 2.1 Add tests in `tests/Unit/Tools/ToolRegistryTest.php` for: read grant hides write and delete tools; write grant; calling a hidden tool gives `Unknown tool: <name>` without calling the provider; grant none; a hidden tool still collides. Update the existing tests to grant `delete` through a resolver stub. Then inject `GrantResolver` into `lib/Tools/ToolRegistry.php` and filter in `catalog()` after the collision check; verify with `composer test:unit`
  - tdd: yes — new filtering behaviour
  - red: `composer test:unit -- --filter ToolRegistryTest` → `ToolRegistryTest::testRefusesAToolAboveTheGrantWithoutCallingTheProvider demo_remove must not be callable with a read grant` (5 failures; the collision test passed already, it pins order)
  - Acceptance: the "Grants filter tools" and "Chorus enforces grants" scenarios pass; all earlier registry tests still pass
- [x] 2.2 Make `ToolRegistry::APP_ID_PATTERN` public so the commands reuse it instead of copying it; verify with `composer test:unit`
  - tdd: no — visibility only; refactors the owner instead of duplicating the rule
  - Acceptance: one definition of the app id rule

## 3. Admin surface and cleanup

- [x] 3.1 Add tests in `tests/Unit/Command/` (Symfony `CommandTester`; add `symfony/console` to require-dev if `nextcloud/ocp` does not bring it) for set, replace, remove, list JSON, and each refusal (level, user, group, app id, target count) with its exact message; then add `lib/Command/GrantSet.php`, `GrantRemove.php`, `GrantList.php` (shared target parsing in `TargetedGrantCommand.php`, refusals as `GrantCommandException`) and register them in `appinfo/info.xml` `<commands>`; verify with `composer test:unit`
  - tdd: yes — new commands with exact error messages
  - red: `composer test:unit -- --filter GrantCommandsTest` → `Error: Class "OCA\Chorus\Command\GrantSet" not found`
  - Acceptance: every "occ commands manage grants" scenario passes; refusals leave the store untouched
- [x] 3.2 Add a test for `lib/Listener/RemoveGrantsOfDeletedTarget.php` (UserDeletedEvent → `removeTarget('user', uid)`, GroupDeletedEvent → `removeTarget('group', gid)`); then add the listener and register both events in `lib/AppInfo/Application.php`; verify with `composer test:unit`
  - tdd: yes — new cleanup behaviour
  - red: `composer test:unit -- --filter RemoveGrantsOfDeletedTargetTest` → `Error: Class "OCA\Chorus\Listener\RemoveGrantsOfDeletedTarget" not found`
  - Acceptance: both deletion scenarios pass at unit level

## 4. Integration, contract and docs

- [x] 4.1 In `scripts/smoke.sh`, take an `SMOKE_OCC` command (default `docker compose exec -T -u www-data nextcloud php /var/www/html/occ`); check `files_write` is not listed and a call is refused as unknown; run `chorus:grant:set files delete --user=$NC_USER`; keep the existing checks; remove the grant at the end. Set `SMOKE_OCC` in `scripts/smoke-package.sh`; verify with `docker compose up -d && ./scripts/smoke.sh`
  - tdd: no — end-to-end check of 1–3
  - Acceptance: smoke passes on Nextcloud 35; the hidden-tool checks fail if the filter is removed
- [x] 4.2 Set `Contract::VERSION` to `0.3.0` in `lib/Provider/Contract.php` and in `docs/writing-a-provider.md`; update `tests/Unit/CapabilitiesTest.php` if it pins the version; verify with `composer test:unit`
  - tdd: no — a constant value
  - Acceptance: code, test and guide state 0.3.0
- [x] 4.3 Add a "Grants" rule to `docs/writing-a-provider.md` (hints decide the level, wrong hints are a security issue) and a grants section to `README.md` (the occ commands, default `read`); tick roadmap item 2; verify by reading
  - tdd: no — documentation only
  - Acceptance: a provider author learns that hints gate access; an admin learns the three commands
- [x] 4.4 Add `### Added` (grants, occ commands) and `### Changed` (contract 0.3.0: write and delete tools hidden until granted) entries under Unreleased in `CHANGELOG.md`; verify by reading
  - tdd: no — documentation only
  - Acceptance: both entries present
- [x] 4.5 Run `composer lint`, `composer test:unit` and `./scripts/smoke.sh`
  - tdd: no — regression check
  - Acceptance: all pass

## Workflow follow-up

- Open the PR; delete `todo/add-per-user-grants.md` in it.
- Archive after CI is green on the PR head.
- Merge only when a human asks.
