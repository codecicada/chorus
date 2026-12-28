# Tasks

## 1. Errors

- [x] 1.1 Test in `tests/Unit/Tools/ToolRegistryTest.php` which errors are marked, then mark them in `lib/Tools/ToolRegistry.php` and describe it in `docs/writing-a-provider.md`. Verify: `./scripts/dev.sh composer test:unit -- --filter ToolRegistryTest`
  - tdd: yes — an unmarked error looks like any other
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ClientsApiControllerTest'` → `testOnlyAProvidersErrorTextIsMarked`: `- 1 => 'Untrusted: the error may hold text written by other people. …'`
  - Acceptance: a provider's error and refused argument have the notice, Chorus's own errors do not

## 2. Lists of clients

- [x] 2.1 Test in `tests/Unit/Controller/AppClientsApiControllerTest.php` and `OAuthClientsApiControllerTest.php` that a program gets 403, then add `requireUserToRead()` to `lib/Controller/UserSignInGuard.php` and call it in both list routes. Verify: `./scripts/dev.sh composer test:unit -- --filter ClientsApiControllerTest`
  - tdd: yes — a route without the guard answers as before
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ClientsApiControllerTest'` → `testAProgramReadsNoList`: `Failed asserting that exception of type "OCP\AppFramework\OCS\OCSForbiddenException" is thrown.`
  - Acceptance: both lists answer the user's own sign-in only
- [x] 2.2 Check both lists with an app password in `scripts/smoke.sh`. Verify: run it against Nextcloud 34 and 35
  - tdd: no — the smoke test signs in for real
  - Acceptance: 403 with an app password, and the lists as before with the login password

## 3. Docs and test setup

- [x] 3.1 Name the supported version in `SECURITY.md`, bind the port in `docker-compose.yml` and `docker-compose.package.yml` to `127.0.0.1`, and add the changes to `README.md` and `CHANGELOG.md`. Verify: `docker compose port nextcloud 80`
  - tdd: no — texts and configuration
  - Acceptance: the test Nextcloud is reachable at `localhost` only

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
