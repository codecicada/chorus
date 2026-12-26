# Tasks

`UT` below is `./scripts/dev.sh composer test:unit --`. `SMOKE` is `./scripts/smoke.sh`.

## 1. Guard

- [x] 1.1 Add `lib/Controller/UserSignInGuard.php`: `isUserSignIn()` and `requireUserSignIn()`
  - tdd: yes — `tests/Unit/Controller/UserSignInGuardTest.php` fails first with a guard that checks `app_password` only
  - red: `UT --filter UserSignInGuardTest` → `testEverythingElseIsRefused` with data set "a one-time login token, which leaves no mark": Failed asserting that true is false. The same guard, over HTTP: `POST /api/v1/fallback` with a one-time token as Bearer, confirmation skipped → 200 `{"level":"none"}`
  - red: `UT --filter testABearerTokenIsRefusedWhateverSessionItOpened`, before the Bearer check → Bearer token: Failed asserting that true is false. Over HTTP, a browser session with a Bearer header approved a client (303 with a code) and set the fallback (200)
  - Verify: `UT --filter UserSignInGuardTest`
  - Acceptance: a login session and the login password pass; an app password, any Bearer token, a one-time token, another user's session, an old confirmation and no session are refused

## 2. OAuth pages

- [x] 2.1 Refuse in `AuthorizationServerController::authorize()` and `consent()`, and drop a waiting approval
  - tdd: yes — `tests/Unit/Controller/AuthorizationServerControllerTest.php` and the smoke test fail first
  - red: `UT --filter AuthorizationServerControllerTest` → `testAnAppPasswordApprovesNothing` Failed asserting that an instance of class RedirectResponse is an instance of class TemplateResponse
  - red: `SMOKE` against the code before this change → `FAIL: a program with an app password (Basic) approved an OAuth client for itself at delete (200 , then 303)`
  - Verify: `UT --filter AuthorizationServerControllerTest`, `SMOKE`
  - Acceptance: status 400, no redirect, no code, no nonce in the page or the session, no document fetched

## 3. Write APIs

- [x] 3.1 Call the guard first in the six writes of `GrantsApiController`, `OAuthClientsApiController` and `OAuthSettingsApiController`
  - tdd: yes — `UserSignInGuardTest::testEveryWriteApiAsksTheGuardFirst`, which finds the routes itself, and the smoke test fail first
  - red: `UT --filter testEveryWriteApiAsksTheGuardFirst` → 6 of 6 data sets, among them "OAuthClientsApiController::update": Failed asserting that exception of type "OCSBadRequestException" matches expected exception "OCSForbiddenException"
  - red: `SMOKE` with only 2.1 in place → `FAIL: a write with an app password (Basic, password confirmation skipped) returned 200, expected 403: … "data":{"maxLevel":"delete"}`
  - Verify: `UT --filter UserSignInGuardTest`, `SMOKE`
  - Acceptance: 403 `Password confirmation is required` with Basic and Bearer, with and without Nextcloud's own check; nothing changes; reads answer 200

## 4. Smoke test and docs

- [x] 4.1 Add the section after the client level checks in `scripts/smoke.sh`, restore `allowed_no_password_confirmation_ranges` in `cleanup`, and run `cleanup` on a signal too
  - tdd: no — it is the test; its red lines are under 2.1 and 3.1
  - Verify: `SMOKE`, then `occ config:system:get allowed_no_password_confirmation_ranges` prints nothing
  - Acceptance: every write is tried while Nextcloud skips the confirmation, which one of Nextcloud's own writes proves first
- [x] 4.2 Update `README.md` and add one bullet under `## Unreleased` in `CHANGELOG.md`
  - tdd: no — docs
  - Verify: `openspec validate guard-app-password-sessions --type change --strict`
  - Acceptance: both say what an app password may no longer do, and that reading still works
