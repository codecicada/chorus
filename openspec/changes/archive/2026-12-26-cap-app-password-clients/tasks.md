# Tasks

`UT` below is `./scripts/dev.sh composer test:unit --`.

## 1. Clients and their limits

- [x] 1.1 Add `Level::lowestCap()` to `lib/Grants/Level.php`
  - tdd: yes — `tests/Unit/Grants/LevelTest.php` fails first on the missing method
  - red: `UT --filter LevelTest` → `LevelTest::testTheLowestCapCounts` Error: Call to undefined method OCA\Chorus\Grants\Level::lowestCap()
  - Verify: `UT --filter LevelTest`
  - Acceptance: null never wins over a cap; the lowest cap counts
- [x] 1.2 Add `lib/AppClients/{AppClient,IAppClientStore,AppClientStore}.php` and `lib/Migration/Version002500Date20261226000200.php`
  - tdd: no — queries and schema run only in Nextcloud; smoke covers them, and the unit tests use `FakeAppClientStore`
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: one row per token id; a limit is read through `Level::storedCap()`
- [x] 1.3 Add `lib/AppClients/AppClients.php`: find the app passwords behind a request, record them and give their limit
  - tdd: yes — `tests/Unit/AppClients/AppClientsTest.php` fails first on the missing classes
  - red: `UT --filter AppClientsTest` → `AppClientsTest::testFindsTheAppPasswordsOfTheSessionAndTheHeaderOnce` Error: Interface "OCA\Chorus\AppClients\IAppClientStore" not found
  - red: without the second read after adding → `AppClientsTest::testTwoFirstRequestsAtOnceKeepOneRowAndItsLimit` Failed asserting that null is identical to an object of class "OCA\Chorus\Grants\Level"
  - Verify: `UT --filter AppClientsTest`
  - Acceptance: only permanent tokens count; name and last use change at most hourly; a database error is thrown
- [x] 1.4 Look both credentials up in `lib/Mcp/SignIn.php` and give `Caller` the lowest cap
  - tdd: yes — `tests/Unit/Mcp/SignInTest.php` fails first
  - red: with the header left out → `SignInTest::testALimitedAppPasswordCapsTheCallerForTheRequestOnly` "Basic next to a browser session": Failed asserting that two variables reference the same object
  - red: with the session left out → the same test, "its session with a wrong password": Failed asserting that two variables reference the same object
  - red: without the user check → `SignInTest::testRefusesAnAppPasswordThatDoesNotSignTheUserIn` "of another user, in the header": Failed asserting that an instance of class MockObject_IUser is an instance of class OCP\AppFramework\Http\JSONResponse
  - Verify: `UT --filter 'SignInTest|McpControllerTest'`
  - Acceptance: every way to send a limited app password is limited; an ended one or another user's gets 401; a login password has no limit

## 2. API

- [x] 2.1 Add `lib/Controller/AppClientsApiController.php`
  - tdd: yes — `tests/Unit/Controller/AppClientsApiControllerTest.php` fails first
  - red: without its own check → `AppClientsApiControllerTest::testAnAppPasswordChangesNoLevel` expected a 403
  - Verify: `UT --filter AppClientsApiControllerTest`
  - Acceptance: scoped to the signed-in user; the PUT refuses an app-password session itself; the attributes are asserted
- [x] 2.2 Refuse the PUT with a Bearer header too
  - tdd: yes — `tests/Unit/Controller/AppClientsApiControllerTest.php` fails first
  - red: without the check → `AppClientsApiControllerTest::testABearerTokenChangesNoLevel` expected a 403
  - Verify: `UT --filter AppClientsApiControllerTest`
  - Acceptance: 403 for any case of the scheme; Basic with the login password still works
- [x] 2.3 Replace the PUT's own check with the shared `UserSignInGuard::requireUserSignIn()`
  - tdd: yes — `AppClientsApiControllerTest` and `UserSignInGuardTest`, which covers every OCS write route, fail without the call
  - red: without the call → `AppClientsApiControllerTest::testAProgramChangesNoLevel` expected a 403
  - Verify: `UT --filter 'AppClientsApiControllerTest|UserSignInGuardTest'`
  - Acceptance: one check for every write API; 403 `Password confirmation is required`; the cases of 2.1 and 2.2 are now in `UserSignInGuardTest`

## 3. Lifetime

- [x] 3.1 Add `lib/Listener/RemoveAppClients.php` and register it in `lib/AppInfo/Application.php`
  - tdd: yes — `AppClientsTest` fails first
  - red: without the token type check → `AppClientsTest::testAnEndedBrowserSessionTouchesNothing` LoggerInterface::error(...) was not expected to be called
  - Verify: `UT --filter AppClientsTest`
  - Acceptance: a revoked app password leaves the list and may do nothing; a failure is logged, never thrown
- [x] 3.2 Add `lib/BackgroundJob/AppClientCleanup.php` and register it in `appinfo/info.xml`
  - tdd: yes — `AppClientsTest::testTheDailyJobRemovesOnlyUnusedClientsWithoutALimit` fails first on the missing class
  - red: `UT --filter AppClientsTest` → Error: Interface "OCA\Chorus\AppClients\IAppClientStore" not found
  - Verify: `UT --filter AppClientsTest`
  - Acceptance: a client with a limit stays, however long unused

## 4. Personal settings

- [x] 4.1 Show the second list in `lib/Settings/Personal.php`, `templates/settings/personal.php`, `js/personal-settings.js` and `css/personal-settings.css`; both lists use the same functions
  - tdd: yes — `tests/Unit/Settings/PersonalTest.php` fails first
  - red: `UT --filter PersonalTest` → `PersonalTest::testSaysThatTheLimitOfAnAppPasswordCoversChorusOnly` Failed asserting that the template contains "The limit covers Chorus only"
  - Verify: `UT --filter PersonalTest`; set a limit on the page at desktop and phone width, light and dark
  - Acceptance: names stay text; one function asks for the password

## 5. Smoke, docs and changelog

- [x] 5.1 Add the app password section to `scripts/smoke.sh`
  - tdd: no — smoke checks the running app
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes
- [x] 5.2 Describe the limits in `README.md` and add an Unreleased entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta spec
- [x] 5.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate cap-app-password-clients --type change --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
