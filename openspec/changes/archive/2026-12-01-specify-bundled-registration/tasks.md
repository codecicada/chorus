# Tasks

## 1. Event and registry

- [x] 1.1 Rewrite `tests/Unit/Provider/RegisterToolProvidersEventTest.php`: `getProviders()` returns app id to class; a later `register()` for the same app replaces the earlier; the event has no `registerBundled()` method. Then remove `registerBundled()`, `$bundled` and the flag from `lib/Provider/RegisterToolProvidersEvent.php`; verify with `composer test:unit -- --filter RegisterToolProvidersEventTest`
  - tdd: yes — changes the contract class
  - red: `composer test:unit -- --filter RegisterToolProvidersEventTest` → `Tests: 3, Assertions: 5, Failures: 3.`
  - Acceptance: scenarios "No bundled registration on the event" and "Registrations as read by Chorus"
- [x] 1.2 Add tests in `tests/Unit/Tools/ToolRegistryTest.php`: a bundled provider is used when no app registers one; an app's registration replaces the bundled one. Then add `lib/Tools/BundledProviders.php` (the list, `all()`, a constructor taking the list for tests), take it in `ToolRegistry`'s constructor and merge it in `registrations()` under the event's registrations; update the other `new ToolRegistry(...)` callers; verify with `composer test:unit`
  - tdd: yes — moves the bundled behaviour
  - red: `composer test:unit -- --filter ToolRegistryTest` → `Error: Class "OCA\Chorus\Tools\BundledProviders" not found`
  - Acceptance: the three scenarios of "Bundled providers yield to the app's own provider"
- [x] 1.3 Remove `lib/Listener/RegisterBundledProviders.php` and its registration in `lib/AppInfo/Application.php`; move its test to `tests/Unit/Tools/BundledProvidersTest.php` (the five bundled app ids and classes); verify with `composer test:unit` and `composer lint`
  - tdd: no — refactors the owner of the bundled list instead of keeping two
  - Acceptance: no reference to `RegisterBundledProviders` or `registerBundled` remains in `lib/` and `tests/`

## 2. Version and docs

- [x] 2.1 `lib/Provider/Contract.php` to `0.5.0`; CHANGELOG `Unreleased` under Changed; `docs/writing-a-provider.md` (contract version, incubated providers); AGENTS.md's one-line exception now names `lib/Tools/BundledProviders.php`; verify with `composer test:unit` and `./scripts/smoke.sh`
  - tdd: no — version and docs; the capability test pins the version
  - Acceptance: `chorus.providerContract` is `0.5.0` in the smoke run

## Workflow follow-up

- Open the pull request; on verified green, archive the change (the plan `todo/specify-bundled-registration.md` goes with it), then merge on explicit request.
