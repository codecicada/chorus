# Tasks

## 1. Store

- [x] 1.1 Add `listUserGrants(string $userId, int $now)` and `deleteUserGrant(string $userId, string $grantId): int` to `lib/OAuth/IOAuthStore.php`, `lib/OAuth/OAuthStore.php` and `tests/Unit/OAuth/FakeOAuthStore.php`; leave `deleteGrant` unchanged
  - tdd: yes — `tests/Unit/OAuth/UserGrantsTest.php` fails first on the missing methods
  - red: `./scripts/dev.sh composer test:unit -- --filter 'UserGrantsTest|OAuthClientsApiControllerTest|PersonalTest'` → `UserGrantsTest::testListsOnlyTheUsersLiveGrantsNewestExpiryFirst` Error: Call to undefined method OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore::listUserGrants()
  - Verify: `./scripts/dev.sh composer test:unit -- --filter UserGrantsTest`
  - Acceptance: only the user's grants with an unexpired refresh token are listed, each with its newest expiry; another user's grant id deletes nothing
- [x] 1.2 In `TokenService::refresh` (`lib/OAuth/TokenService.php`), after issuing, check the used refresh token still exists; if a revoke removed it, delete the grant again and answer `invalid_grant`
  - tdd: yes — `TokenServiceTest::testARevokeDuringARefreshIsNotUndone` fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter testARevokeDuringARefreshIsNotUndone` → `TokenServiceTest::testARevokeDuringARefreshIsNotUndone` expected invalid_grant
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TokenServiceTest`
  - Acceptance: a refresh racing a revoke leaves no token of the grant

## 2. API

- [x] 2.1 Add `lib/Controller/OAuthClientsApiController.php`: `GET /api/v1/oauth/clients` and `DELETE /api/v1/oauth/clients/{grantId}`, both `#[NoAdminRequired]`, the DELETE with non-strict `#[PasswordConfirmationRequired]`, 404 `No such MCP client` for an unknown or foreign grant
  - tdd: yes — `tests/Unit/Controller/OAuthClientsApiControllerTest.php` fails first on the missing class
  - red: `./scripts/dev.sh composer test:unit -- --filter 'UserGrantsTest|OAuthClientsApiControllerTest|PersonalTest'` → `OAuthClientsApiControllerTest::testIsAnOcsController` Error: Class "OCA\Chorus\Controller\OAuthClientsApiController" not found
  - Verify: `./scripts/dev.sh composer test:unit -- --filter OAuthClientsApiControllerTest`
  - Acceptance: every scenario of "List own clients" and "Revoke own client" except the password one matches a passing test; the attributes are asserted

## 3. Personal settings

- [x] 3.1 Add `lib/Settings/Personal.php`, `lib/Settings/PersonalSection.php`, `templates/settings/personal.php`, `js/personal-settings.js`, `css/personal-settings.css`, and register both in `appinfo/info.xml`
  - tdd: yes — `tests/Unit/Settings/PersonalTest.php` fails first on the missing classes
  - red: `./scripts/dev.sh composer test:unit -- --filter 'UserGrantsTest|OAuthClientsApiControllerTest|PersonalTest'` → `PersonalTest::testRendersThePersonalPageInTheChorusSection` Error: Class "OCA\Chorus\Settings\Personal" not found
  - Verify: `./scripts/dev.sh composer test:unit -- --filter PersonalTest`
  - Acceptance: the section is "Chorus"; the page gets the clients endpoint; the script builds rows with `textContent` only and calls `OC.PasswordConfirmation.requirePasswordConfirmation` before the DELETE

## 4. Smoke, docs and changelog

- [x] 4.1 In `scripts/smoke.sh`, list the admin's clients, refuse another user's DELETE with 404, revoke with 200, and check the access token then gets 401
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 4.2 Mention the personal section in `README.md` and add an Unreleased entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta spec
- [x] 4.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate let-users-revoke-mcp-clients --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
