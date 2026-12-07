# Tasks

## 1. Sign-in

- [x] 1.1 In `lib/Mcp/SignIn.php`, refuse a request without a `Basic` or `Bearer` `Authorization` header and without `PHP_AUTH_USER`, before taking the session user, and read a Bearer token of any scheme case; update the class comment, and the comments naming browser sessions in `lib/Controller/McpController.php`
  - tdd: yes — new `SignInTest` cases (session user without a header refused; with Basic, with lower-case `basic`, with `PHP_AUTH_USER` passes) fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter SignInTest` → `SignInTest::testABrowserSessionAloneIsRefused` Failed asserting that an instance of class MockObject_IUser_5a18c7ca is an instance of class OCP\AppFramework\Http\JSONResponse.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter SignInTest`
  - Acceptance: the "Browser session without credentials" scenario and the unchanged scenarios of "Signed-in users only" match passing tests
- [x] 1.2 In `tests/Unit/Controller/McpControllerTest.php`, with a real `SignIn`, check that a refused Bearer token and a Bearer request whose tool throws both leave no `user_id` in the session
  - tdd: no — pins existing behaviour (`end()` in a `finally`; a refusal returns before setting the session)
  - Verify: `./scripts/dev.sh composer test:unit -- --filter McpControllerTest`
  - Acceptance: both tests pass

## 2. Smoke, docs and changelog

- [x] 2.1 In `scripts/smoke.sh`, after the browser sign-in of the grants API checks, POST `ping` to the endpoint with only the cookie (and a trusted `Origin`) and expect 401
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes
- [x] 2.2 Say in `README.md` that clients send HTTP Basic (app password) or a Bearer token and that browser sessions are refused; add an Unreleased Security entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta spec
- [x] 2.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate refuse-browser-sessions-at-mcp --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
