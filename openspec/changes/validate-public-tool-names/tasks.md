# Tasks

## 1. Registry

- [x] 1.1 Add tests in `tests/Unit/Tools/ToolRegistryTest.php` for a 65-character public name (dropped, one warning) and a 64-character one (listed); then add the public name check in `lib/Tools/ToolRegistry.php`; verify with `composer test:unit`
  - tdd: yes — new rejection behaviour in the registry
  - red: `composer test:unit` → `1) ToolRegistryTest::testDropsAToolWhosePublicNameIsLongerThan64Characters Failed asserting that two arrays are identical.`
  - Acceptance: a tool whose public name is 65 characters is not listed and one warning is logged; 64 characters is listed
- [x] 1.2 Add tests for the app ids `_demo`, `demo_`, `1demo` and `My-App` (no tools listed or callable, one warning each); then change `APP_ID_PATTERN` in `lib/Tools/ToolRegistry.php` to `^[a-z][a-z0-9_]{0,62}[a-z0-9]$`; verify with `composer test:unit`
  - tdd: yes — new rejection behaviour in the registry
  - red: `composer test:unit` → `testIgnoresAProviderWhoseAppIdBreaksNextcloudsRule with data set "trailing underscore" ('demo_') Failed asserting that two arrays are identical.`
  - Acceptance: both providers are ignored with a warning; `demo` and `files` still work
- [x] 1.3 Add tests for app `deck` tool `board_list` and app `deck_board` tool `list`, in both registration orders: no `deck_board_list` listed, a call is refused as unknown, one warning naming both apps; then drop cross-app collisions in `lib/Tools/ToolRegistry.php`; verify with `composer test:unit`
  - tdd: yes — changes which tool survives a collision
  - red: `composer test:unit` → `testDropsBothToolsWhenTwoAppsPublishTheSameName with data set "deck first" Expectation failed for method name is "warning" when invoked at least once`
  - Acceptance: both tools are dropped in both orders; the same-app duplicate test still keeps the first

- [x] 1.4 From review: add tests for a tool name and an app id with a trailing newline and for the numeric app id `123`; then add the `D` modifier to the three patterns and cast the app id to string in `lib/Tools/ToolRegistry.php`; verify with `composer test:unit`
  - tdd: yes — `$` without `D` accepts a final newline; a numeric key reaches `preg_match` as an int
  - red: `composer test:unit` → `testIgnoresAProviderWhoseAppIdBreaksNextcloudsRule with data set "numeric" ('123') TypeError: preg_match(): Argument #2 ($subject) must be of type string, int given`
  - Acceptance: both names are dropped with a warning; app id `123` is ignored with a warning instead of failing `tools/list`
- [x] 1.5 Add a test for a collision where the user has only one of the two apps enabled: the tool of the enabled app is listed; verify with `composer test:unit`
  - tdd: no — pins behaviour that 1.3 already has
  - Acceptance: `deck_board_list` from `deck` is listed for a user without `deck_board`

## 2. Contract and docs

- [x] 2.1 Set `Contract::VERSION` to `0.2.0` in `lib/Provider/Contract.php` and the contract version in `docs/writing-a-provider.md`; verify with `git grep -n "0\.1\.0" -- lib docs` printing no contract version
  - tdd: no — a constant value; no test reads it
  - Acceptance: the code and the guide state 0.2.0
- [x] 2.2 Describe the public name rule, the app id rule and collisions in the "Names" rule of `docs/writing-a-provider.md`; verify by reading it
  - tdd: no — documentation only
  - Acceptance: the guide states the 64-character limit, Nextcloud's app id rule and that colliding tools are dropped
- [x] 2.3 Add a `### Changed` entry under Unreleased in `CHANGELOG.md`; verify by reading it
  - tdd: no — documentation only
  - Acceptance: the entry names contract 0.2.0 and the three rule changes

## 3. Integration

- [x] 3.1 Run `composer lint` and `composer test:unit`, then `scripts/smoke.sh` against Nextcloud 35
  - tdd: no — regression check
  - Acceptance: lint and unit tests pass; `tools/list` still serves the `files_*` tools

## Workflow follow-up

- Open the PR; delete `todo/validate-public-tool-names.md` in it.
- Archive after CI is green on the PR head.
- Merge only when a human asks.
