# Tasks

## 1. Token endpoint

- [x] 1.1 Give `lib/OAuth/TokenService.php` an `IUserManager`; in `refresh()` refuse a user who is missing or disabled with `invalid_grant` and delete the grant of a disabled user, and in `exchangeCode()` refuse such a user with `invalid_grant`; pass the manager in `tests/Unit/OAuth/TokenServiceTest.php`, `tests/Unit/OAuth/OAuthLifecycleTest.php` and `tests/Unit/Controller/AuthorizationServerControllerTest.php`
  - tdd: yes — new `TokenServiceTest` and controller cases for a disabled and a deleted user fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TokenServiceTest|AuthorizationServerControllerTest'` → `AuthorizationServerControllerTest::testNoTokensForADisabledUser` Failed asserting that 200 is identical to 400.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'TokenServiceTest|AuthorizationServerControllerTest'`
  - Acceptance: the "Tokens only for enabled users" scenarios match passing tests; the "Disabled user" scenario of "Bearer token at the endpoint" matches an existing `SignIn` test

## 2. Listeners

- [x] 2.1 Add `lib/Listener/RevokeOAuthOfChangedPassword.php` (`PasswordUpdatedEvent`) and `lib/Listener/RevokeOAuthOfDisabledUser.php` (`UserChangedEvent`, feature `enabled`, new value false), each catching `\Throwable` and logging an error; register both in `lib/AppInfo/Application.php`
  - tdd: yes — `tests/Unit/Listener/RevokeOAuthListenersTest.php` fails first on the missing classes
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TokenServiceTest|AuthorizationServerControllerTest|RevokeOAuthListenersTest'` → `RevokeOAuthListenersTest::testPasswordChangeRevokesTheUsersCodesAndTokens` Error: Class "OCA\Chorus\Listener\RevokeOAuthOfChangedPassword" not found
  - Verify: `./scripts/dev.sh composer test:unit -- --filter RevokeOAuthListenersTest`
  - Acceptance: the "Password changed", "User disabled" and "Revocation fails" scenarios match passing tests; enabling a user or changing another feature revokes nothing

## 3. Smoke, changelog, checks

- [x] 3.1 In `scripts/smoke.sh`, reset the second user's password through the provisioning API and check that its access token gets 401 at the MCP endpoint and its refresh token 400 `invalid_grant`; then the same for a disable, and again after the user is enabled
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes
- [x] 3.2 Add an Unreleased Security entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: the entry matches the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate revoke-tokens-on-password-change --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
