# Tasks

## 1. Shared validation

- [x] 1.1 Add `tests/Unit/Grants/GrantInputTest.php` for each refusal (app id, level, user, group, target count) with its exact message and each accepted target; then move `validApp`, the level check and `target()` from `lib/Command/TargetedGrantCommand.php` and `GrantSet.php` into `lib/Grants/GrantInput.php` throwing `lib/Grants/InvalidGrantInputException`; make `GrantSet`, `GrantRemove` and `GrantList` call it and delete `lib/Command/GrantCommandException.php`; verify with `composer test:unit`
  - tdd: yes — new class carrying the shared rule
  - red: `composer test:unit -- --filter GrantInputTest` → `Error: Class "OCA\Chorus\Grants\GrantInput" not found`
  - Refactors the owner (`TargetedGrantCommand`) instead of duplicating its checks
  - Acceptance: `GrantInputTest` and `GrantCommandsTest` (only its constructor calls changed) pass; no input check is left in `lib/Command/`

## 2. Admin API

- [x] 2.1 Add `tests/Unit/Controller/GrantsApiControllerTest.php` for list (all, one app), set (user, group, default), remove (found, missing), and each refusal giving `OCSBadRequestException` with occ's message and no store call; then add `lib/Controller/GrantsApiController.php` (`OCSController`, `#[ApiRoute]`, no `NoAdminRequired`, no `NoCSRFRequired`); verify with `composer test:unit`
  - tdd: yes — new endpoints with exact refusals
  - red: `composer test:unit -- --filter GrantsApiControllerTest` → `Error: Class "OCA\Chorus\Controller\GrantsApiController" not found`
  - Adds `Grant::toArray()` and uses it in `GrantList`, so occ and the API share one row shape
  - Acceptance: the "Admin API manages grants" list/set/remove scenarios and the "API refuses what occ refuses" scenarios pass at unit level; the class has neither attribute (asserted by reflection)
- [x] 2.2 Add `ToolRegistry::appIds()` (app ids with a registered provider) with a test in `tests/Unit/Tools/ToolRegistryTest.php`; verify with `composer test:unit`
  - tdd: yes — new public method
  - red: `composer test:unit -- --filter testAppIds` → `Error: Call to undefined method OCA\Chorus\Tools\ToolRegistry::appIds()`
  - Acceptance: returns the registered app ids, sorted, without ids that break the app id rule

## 3. Settings page

- [x] 3.1 Add `lib/Settings/AdminSection.php` (`IIconSection`, id `chorus`) and `lib/Settings/Admin.php` (`ISettings`, section `chorus`, initial state `endpoint` and `apps`), register both in `appinfo/info.xml` `<settings>`, add `templates/settings/admin.php`, `js/admin-settings.js`, `css/admin-settings.css`, `img/app.svg`, `img/app-dark.svg`; add unit tests for `Admin` (section, initial state) in `tests/Unit/Settings/AdminTest.php`; verify with `composer test:unit` and in a browser on the dev instance
  - tdd: no — wiring and markup; behaviour is checked in the browser and by the smoke test
  - Acceptance: Settings → Administration → Chorus lists grants by app, sets and removes user, group and default grants, and shows `Unknown user: nobody` on a refused set
  - Checked on Nextcloud 35.0.3 in a browser: set `files` write for group `staff`, refused user `nobody` with the message and an unchanged list, set and removed the default, changed a row's level; `occ chorus:grant:list` agreed
- [x] 3.2 Add `templates js css img` to `scripts/package.sh` and `templates` to `composer lint`, and mount them in `docker-compose.yml`; verify with `./scripts/package.sh HEAD` listing the files (`tar tzf`)
  - tdd: no — packaging
  - Acceptance: the package holds `chorus/templates/settings/admin.php`, `chorus/js/admin-settings.js`, `chorus/css/admin-settings.css`

## 4. Integration and docs

- [x] 4.1 Extend `scripts/smoke.sh` with the API: set, list, remove, remove missing, a refusal with occ's message, a non-admin 403, and a browser-session `POST` without token or `OCS-APIRequest` refused; verify with `docker compose up -d && ./scripts/smoke.sh`
  - tdd: no — end-to-end check of the scenarios above
  - Acceptance: every "Admin API manages grants" scenario is exercised against a live Nextcloud; the smoke test leaves no grant or user behind
  - Passed on Nextcloud 35.0.3 (`NC_PORT=8081`); `occ chorus:grant:list` empty and no smoke user afterwards
- [x] 4.2 Update `README.md` (Grants: the settings page), `CHANGELOG.md` (Unreleased); verify by reading
  - tdd: no — docs
  - Acceptance: README names the page and the API path; the roadmap no longer says the page is still to come

## Workflow follow-up

- Open the PR; archive after CI is green on the PR head.
