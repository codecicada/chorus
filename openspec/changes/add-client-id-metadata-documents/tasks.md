# Tasks

## 1. Registration switch

- [x] 1.1 Add `oauth_registration_enabled` (default true) to `lib/OAuth/OAuthConfig.php`; `/oauth/register` answers 404 and `metadata()` leaves out `registration_endpoint` while it is off, in `lib/Controller/AuthorizationServerController.php`
  - tdd: yes — `AuthorizationServerControllerTest` cases for "Registration off" fail first
  - red: `AuthorizationServerControllerTest` and `AuthorizationRequestTest` before the change: 45 tests, 37 errors, 8 failures (`TypeError` on the old `from()` and constructor)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter AuthorizationServerControllerTest`
  - Acceptance: off gives 404 and no `registration_endpoint`; on is unchanged
- [x] 1.2 Take an optional `registration` in `lib/Controller/OAuthSettingsApiController.php` and return it from GET and POST; add the checkbox to `templates/settings/admin.php` and `js/admin-settings.js`
  - tdd: yes — an `OAuthSettingsApiControllerTest` case for "Admin turns registration off" fails first
  - red: `AdminTest::testRendersTheAdminPageInTheChorusSection` failed on the missing `oauthRegistration` initial state; the controller change was written before its test, which passed on its first run
  - Verify: `./scripts/dev.sh composer test:unit -- --filter OAuthSettingsApiControllerTest`
  - Acceptance: POST without `registration` leaves it unchanged; the page shows and changes it

## 2. Documents

- [x] 2.1 Add `lib/OAuth/ClientResolver.php`: tell a document URL from a registered id, check the URL ("Document URL"), fetch it ("Document fetch"), check it ("Document contents"), and store the client under `sha256(url)`
  - tdd: yes — `ClientResolverTest` cases per scenario fail first
  - red: `ClientResolverTest` failed with `Class "OCA\Chorus\OAuth\ClientResolver" not found` before the class existed
  - Verify: `./scripts/dev.sh composer test:unit -- --filter ClientResolverTest`
  - Acceptance: every URL and document rule refuses with a message for the error page; a valid document is stored; local hosts, redirects, non-200 and bodies over 5120 bytes are refused; the 61st fetch in an hour is refused
- [x] 2.2 Resolve clients through `ClientResolver` in `AuthorizationRequest::from()`: fetch on the authorization request, never on the consent post
  - tdd: yes — `AuthorizationRequestTest` cases fail first
  - red: `AuthorizationServerControllerTest` and `AuthorizationRequestTest` before the change: 45 tests, 37 errors, 8 failures (`TypeError` on the old `from()` and constructor)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'AuthorizationRequestTest|AuthorizationServerControllerTest'`
  - Acceptance: a fetch failure is an error page with no redirect; the consent post does not fetch
- [x] 2.3 Map a document URL to its stored id at the token endpoint; an unknown one gets `invalid_client`
  - tdd: yes — `AuthorizationServerControllerTest` cases for "Document clients at the token endpoint" fail first
  - red: `AuthorizationServerControllerTest` and `AuthorizationRequestTest` before the change: 45 tests, 37 errors, 8 failures (`TypeError` on the old `from()` and constructor)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter AuthorizationServerControllerTest`
  - Acceptance: exchange and refresh work with the URL; a never-fetched URL gets `invalid_client`
- [x] 2.4 Name the `client_id` host and warn about loopback-only redirects in `templates/oauth/consent.php`
  - tdd: yes — a controller test on the template parameters fails first
  - red: `AuthorizationServerControllerTest` and `AuthorizationRequestTest` before the change: 45 tests, 37 errors, 8 failures (`TypeError` on the old `from()` and constructor)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter AuthorizationServerControllerTest`
  - Acceptance: "Consent page for a document client" holds; text is escaped
- [x] 2.5 Advertise `client_id_metadata_document_supported` `true` in `metadata()`
  - tdd: yes — the metadata test fails first
  - red: `AuthorizationServerControllerTest` and `AuthorizationRequestTest` before the change: 45 tests, 37 errors, 8 failures (`TypeError` on the old `from()` and constructor)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter AuthorizationServerControllerTest`
  - Acceptance: "PKCE is advertised" holds

## 3. Smoke, docs and checks

- [x] 3.1 Add `tests/fixtures/oauth-client-metadata.json`, whose `client_id` is its `raw.githubusercontent.com` URL on `main`
  - tdd: no — fixture
  - Acceptance: valid JSON; `client_id` equals the URL; one loopback redirect URI
- [ ] 3.2 In `scripts/smoke.sh`, turn registration off and on, check the metadata, refuse `https://app.example/`, and, when the fixture URL answers 200, sign in, exchange and refresh with it; otherwise print that the fetch check is skipped
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.3 Add an Unreleased entry to `CHANGELOG.md` and document documents and the switch in `README.md`
  - tdd: no — docs
  - Acceptance: matches the delta spec
- [ ] 3.4 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate add-client-id-metadata-documents --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
