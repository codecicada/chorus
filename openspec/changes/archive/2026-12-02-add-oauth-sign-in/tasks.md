# Tasks

Before 3.2, probe on Nextcloud 35 that a `#[PublicPage]` POST route still sees the user of an
HTTP Basic app password, and runs with no user for an unknown `Authorization: Bearer` token.
Done by reading `OC::handleLogin()` and `Session::tryTokenLogin()` (an unknown token returns
false and the request goes on without a user), then confirmed by the smoke checks in 5.1.

## 1. Storage

- [x] 1.1 Add `lib/Migration/Version001400Date20261202000000.php`: `chorus_oauth_clients` (client id, name, redirect URIs as JSON, created), `chorus_oauth_codes` (code hash, client, user, redirect URI, challenge, expiry) and `chorus_oauth_tokens` (token hash, kind access or refresh, grant id, client, user, expiry, used); unique indexes on the hashes and client id (the release bumps `appinfo/info.xml`, so the step runs on upgrade); verify with `docker compose up -d` (the step runs on install) and `occ db:add-missing-indices` reporting nothing
  - tdd: no — schema, exercised by smoke
  - Acceptance: the three tables exist after an upgrade from 0.13.0
- [x] 1.2 Add `lib/OAuth/OAuthStore.php` (query builder only: insert, find by hash or client id, delete by grant, user or expiry, mark used) behind `lib/OAuth/IOAuthStore.php`, and `tests/Unit/OAuth/FakeOAuthStore.php` in memory; verify with `composer lint`
  - tdd: no — a thin data layer, exercised by smoke; the logic is tested in 2.x through the fake
  - Acceptance: every query filters by an indexed column

## 2. Authorization server logic

- [x] 2.1 Add `tests/Unit/OAuth/ClientRegistrationTest.php`, then `lib/OAuth/ClientRegistration.php`: RFC 7591 input, redirect URI rules (absolute, no fragment, `https` or loopback `http`), public clients only, `client_name` default, error codes; verify with `composer test:unit -- --filter ClientRegistrationTest`
  - tdd: yes — new validation and errors
  - red: `composer test:unit -- --filter ClientRegistrationTest` → `Error: Class "OCA\Chorus\OAuth\ClientRegistration" not found`
  - Acceptance: the three "Client registration" scenarios pass at unit level
- [x] 2.2 Add `tests/Unit/OAuth/AuthorizationRequestTest.php`, then `lib/OAuth/AuthorizationRequest.php`: which errors show a page (unknown client, unregistered redirect URI) and which redirect (`response_type`, PKCE, `resource`, user without Chorus), with `state` kept; verify with `composer test:unit -- --filter AuthorizationRequestTest`
  - tdd: yes — new validation and errors
  - red: `composer test:unit -- --filter AuthorizationRequestTest` → `Error: Class "OCA\Chorus\OAuth\AuthorizationRequest" not found`
  - Acceptance: the "Authorization request" scenarios pass at unit level
- [x] 2.3 Add `tests/Unit/OAuth/TokenServiceTest.php`, then `lib/OAuth/TokenService.php` (with `ITimeFactory` and `ISecureRandom`): issue a code; exchange it (client, redirect URI, S256 verifier, expiry, single use); refresh with rotation; reuse revokes the grant; check a Bearer token (kind, expiry, user exists and has Chorus); verify with `composer test:unit -- --filter TokenServiceTest`
  - tdd: yes — new behaviour
  - red: `composer test:unit -- --filter TokenServiceTest` → `Error: Class "OCA\Chorus\OAuth\TokenService" not found`
  - Acceptance: the "Consent" code rules, "Token request", "Refresh" and the expiry scenario pass at unit level

## 3. HTTP

- [x] 3.1 Add `tests/Unit/Controller/AuthorizationServerControllerTest.php`, then `lib/Controller/AuthorizationServerController.php` and `templates/oauth/{consent,error}.php`: both metadata documents, register (with `#[AnonRateLimit]`), authorize (signed in; consent or error page or redirect), consent (CSRF-checked; approve or deny), token (`no-store`); every route 404 while OAuth is off; verify with `composer test:unit -- --filter AuthorizationServerControllerTest`
  - tdd: yes — new routes
  - red: `composer test:unit -- --filter AuthorizationServerControllerTest` → `Error: Class "OCA\Chorus\Controller\AuthorizationServerController" not found`
  - Acceptance: the metadata, registration, authorization and switch scenarios pass at unit level
- [x] 3.2 In `tests/Unit/Mcp/SignInTest.php` and `tests/Unit/Controller/McpControllerTest.php`, cover: Basic user passes; Bearer token signs in; unknown Bearer gets 401, not throttled; 401 carries `WWW-Authenticate` only with OAuth on; HTML gets 303; Origin after sign-in. Then add `lib/Mcp/SignIn.php` and make `McpController::handle()` `#[PublicPage]`, signing in through it; verify with `composer test:unit -- --filter 'McpController|SignIn'`
  - tdd: yes — the 401 now comes from Chorus
  - red: `composer test:unit -- --filter SignInTest` → `Error: Class "OCA\Chorus\Mcp\SignIn" not found`
  - Acceptance: the modified `mcp-endpoint` scenarios pass at unit level

## 4. Admin and lifecycle

- [x] 4.1 Add `lib/Controller/OAuthSettingsApiController.php` (admin only, OCS) and its test, a switch on the admin page (`templates/settings/admin.php`, `js/admin-settings.js`, `lib/Settings/Admin.php` initial state); verify with `composer test:unit -- --filter 'OAuthSettings|AdminTest'`
  - tdd: yes — a new admin route
  - red: `composer test:unit -- --filter OAuthSettingsApiControllerTest` → `Error: Class "OCA\Chorus\Controller\OAuthSettingsApiController" not found`
  - Acceptance: "Admin switches it on" passes at unit level
- [x] 4.2 Add `lib/Command/OAuthRevoke.php`, a `UserDeletedEvent` listener and `lib/BackgroundJob/OAuthCleanup.php` (daily), with `tests/Unit/OAuth/OAuthLifecycleTest.php` against the fake store; register them in `appinfo/info.xml` and `Application.php`; verify with `composer test:unit -- --filter OAuthLifecycleTest`
  - tdd: yes — new commands and jobs
  - red: `composer test:unit -- --filter OAuthLifecycleTest` → `Error: Class "OCA\Chorus\Command\OAuthRevoke" not found`
  - Acceptance: the "Token lifecycle" scenarios pass at unit level

## 5. Integration

- [x] 5.1 In `scripts/smoke.sh`: with OAuth off, 404 and no `WWW-Authenticate`; turn it on with occ; 401 with `WWW-Authenticate`; both metadata documents; register a loopback client; sign in through the login form, open the authorization request, approve with the page's CSRF token; exchange the code; `tools/list` with the token; the token refused at WebDAV; a wrong verifier, a reused code and a reused refresh token refused; refresh; `occ chorus:oauth:revoke`; turn OAuth off in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through Nextcloud's login, CSRF and database
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 5.2 Docs: README (OAuth sign-in, how to switch it on, what the tokens can do), CHANGELOG `Unreleased`; `lib/OAuth` is core code, which `.github/CODEOWNERS` already gives the core maintainers
  - tdd: no — docs
  - Acceptance: an admin can turn OAuth on and connect a client from the README alone

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
