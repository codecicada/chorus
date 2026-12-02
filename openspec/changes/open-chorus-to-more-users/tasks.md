# Tasks

## 1. Fallback grant

- [x] 1.1 Add `tests/Unit/Grants/FallbackGrantTest.php` (unset is `read`; set `none` and `read`; `write`, `delete` and junk refused with `The fallback must be none or read`), then `lib/Grants/FallbackGrant.php` on `IAppConfig` key `fallback_grant`; make `GrantResolver` use it instead of the `FALLBACK` constant and extend `GrantResolverTest` with "Fallback none"; verify with `composer test:unit -- --filter 'FallbackGrant|GrantResolver'`
  - tdd: yes — new setting and refusal
  - red: `composer test:unit -- --filter 'FallbackGrant|GrantResolver'` → `Error: Class "OCA\Chorus\Grants\FallbackGrant" not found`
  - Acceptance: "Effective grant" and "Fallback grant" scenarios pass at unit level; with nothing set every effective grant is unchanged
- [x] 1.2 Add `lib/Command/GrantFallback.php` (`chorus:grant:fallback [<level>]`) with tests in `tests/Unit/Command/GrantCommandsTest.php`, register it in `appinfo/info.xml`; make `chorus:grant:list` print the current fallback; verify with `composer test:unit -- --filter GrantCommandsTest`
  - tdd: yes — new command
  - red: `composer test:unit -- --filter GrantCommandsTest` → `Error: Class "OCA\Chorus\Command\GrantFallback" not found`
  - Acceptance: "Set the fallback with occ" and "A destructive fallback is refused" pass at unit level
- [x] 1.3 Add `fallback()` and `setFallback()` (`GET`/`POST /api/v1/fallback`) to `lib/Controller/GrantsApiController.php` with tests; verify with `composer test:unit -- --filter GrantsApiControllerTest`
  - tdd: yes — new routes
  - red: `composer test:unit -- --filter GrantsApiControllerTest` → `Error: Call to undefined method OCA\Chorus\Controller\GrantsApiController::fallback()`
  - Acceptance: "Set the fallback through the API" passes at unit level; the routes carry no `NoAdminRequired`
- [x] 1.4 Settings page: a "Fallback grant" select (`templates/settings/admin.php`, `js/admin-settings.js`, initial state in `lib/Settings/Admin.php`), and the hint text naming the current fallback; extend `AdminTest`; verify with `composer test:unit -- --filter AdminTest`
  - tdd: yes — new initial state
  - red: not captured: `AdminTest` and `Admin.php` changed in one step; removing the `fallbackEndpoint` initial state fails `AdminTest`
  - Acceptance: "Fallback on the settings page" covered by the page calling the tested API

## 2. Integration and docs

- [ ] 2.1 In `scripts/smoke.sh`: occ and API set the fallback; `delete` refused; a non-admin gets 403; with fallback `none`, a user with Chorus and no grant lists no tool ("Open to everyone with fallback none"); a user outside the enabled groups gets 412 ("User outside the enabled groups"); put the fallback and the app's group enablement back in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through Nextcloud's app enablement and config
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [ ] 2.2 Docs: README "Open Chorus to more users" (fallback `none`, grant per group, then enable for everyone), GOVERNANCE.md pointer to the `security-model` spec, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: an admin can open Chorus to everyone safely from the README alone

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
