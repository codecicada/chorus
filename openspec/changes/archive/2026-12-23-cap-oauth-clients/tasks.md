# Tasks

`UT` below is `./scripts/dev.sh composer test:unit --`.

## 1. Levels and the caller

- [x] 1.1 Add `Level::storedCap()`, `Level::chosenCap()` and `Level::CAPS` to `lib/Grants/Level.php`
  - tdd: yes — `tests/Unit/Grants/LevelTest.php` fails first on the missing methods
  - red: `UT --filter LevelTest` → `LevelTest::testReadsAStoredCap` Error: Call to undefined method OCA\Chorus\Grants\Level::storedCap()
  - Verify: `UT --filter LevelTest`
  - Acceptance: null is no cap; an unknown stored value is `none`; only `read`, `write` and `delete` can be chosen, anything else throws
- [x] 1.2 Add `lib/Mcp/Caller.php` and narrow with it in `lib/Grants/GrantResolver.php`, after the cache
  - tdd: yes — `tests/Unit/Grants/GrantResolverTest.php` fails first on the missing class
  - red: `UT --filter GrantResolverTest` → `GrantResolverTest::testTheClientsCapNarrowsTheGrant` Error: Class "OCA\Chorus\Mcp\Caller" not found
  - Verify: `UT --filter GrantResolverTest`
  - Acceptance: the lower of grant and cap applies, also to the fallback grant and after the grants were cached

## 2. Storage and tokens

- [x] 2.1 Add `lib/Migration/Version002400Date20261223000400.php`, `maxLevel` to `Code` and `Token`, and the column to every query in `lib/OAuth/OAuthStore.php`; keep it in `FakeOAuthStore::markUsed()`
  - tdd: yes — `tests/Unit/OAuth/UserGrantsTest.php` fails first
  - red: `UT --filter UserGrantsTest` → `UserGrantsTest::testMarkingATokenUsedKeepsItsLevel` Failed asserting that null is identical to an object of class "OCA\Chorus\Grants\Level"
  - Verify: `UT --filter UserGrantsTest`; upgrade an instance that holds tokens and use them
  - Acceptance: tokens from before the migration keep working without a cap
- [x] 2.2 Add `setGrantLevel()` and `setTokenLevel()` to the stores
  - tdd: yes — `UserGrantsTest` fails first on the missing method
  - red: `UT --filter UserGrantsTest` → `UserGrantsTest::testSetsTheLevelOfEveryTokenOfTheUsersOwnGrantOnly` Error: Call to undefined method OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore::setGrantLevel()
  - Verify: `UT --filter UserGrantsTest`
  - Acceptance: every token of the user's own grant changes; another user's or an unknown grant changes nothing
- [x] 2.3 Pass the cap from code to tokens and through `refresh()` in `lib/OAuth/TokenService.php`; replace `userIdForAccessToken()` with `accessToken()`
  - tdd: yes — `tests/Unit/OAuth/TokenServiceTest.php` fails first
  - red: `UT --filter TokenServiceTest` → `TokenServiceTest::testTheCapPassesFromTheCodeToTheTokensAndSurvivesEveryRefresh` Error: Call to undefined method OCA\Chorus\OAuth\TokenService::accessToken()
  - Verify: `UT --filter TokenServiceTest`
  - Acceptance: the cap survives three refreshes; a client without one stays without one
- [x] 2.4 In `refresh()`, read the used token again after storing the new ones and correct their level until it agrees
  - tdd: yes — `TokenServiceTest::testALevelChangeDuringARefreshIsNotUndone` fails first with 2.3 in place
  - red: `UT --filter testALevelChangeDuringARefreshIsNotUndone` → 4 of 6 data sets, first "before the new tokens are stored": Failed asserting that two variables reference the same object. Correcting once instead of repeating fails "again while the refresh corrects its tokens"
  - Verify: `UT --filter TokenServiceTest`
  - Acceptance: whenever the change lands, every token of the grant ends at the new level

## 3. Sign-in, consent and API

- [x] 3.1 Fill `Caller` in `lib/Mcp/SignIn.php` and clear it in `end()`
  - tdd: yes — `tests/Unit/Mcp/SignInTest.php` fails first on the missing class
  - red: `UT --filter SignInTest` → `SignInTest::testABearerSignInCapsTheCallerForTheRequestOnly` Error: Class "OCA\Chorus\Mcp\Caller" not found
  - Verify: `UT --filter 'SignInTest|McpControllerTest'`
  - Acceptance: the cap holds for the request only, also next to a browser session; app passwords have none
- [x] 3.2 In `SignIn`, refuse a Chorus token that has ended or is another user's when a browser session signed the request in
  - tdd: yes — `SignInTest::testASessionDoesNotStandInForAChorusToken` fails first
  - red: `UT --filter SignInTest` → `SignInTest::testASessionDoesNotStandInForAChorusToken` Failed asserting that an instance of class MockObject_IUser is an instance of class OCP\AppFramework\Http\JSONResponse
  - Verify: `UT --filter SignInTest`
  - Acceptance: 401 with the session untouched; an app password sent as Bearer still passes
- [x] 3.3 Ask for the level in `templates/oauth/consent.php` (`css/oauth-consent.css`) and check it in `AuthorizationServerController::consent()`
  - tdd: yes — `tests/Unit/OAuth/ConsentTemplateTest.php` and `AuthorizationServerControllerTest` fail first
  - red: `UT --filter 'ConsentTemplateTest|AuthorizationServerControllerTest'` → `AuthorizationServerControllerTest::testAnApprovalWithoutAValidLevelIssuesNoCode` Failed asserting that an instance of class RedirectResponse is an instance of class TemplateResponse
  - Verify: `UT --filter 'ConsentTemplateTest|AuthorizationServerControllerTest'`
  - Acceptance: `read` is preselected; an approval without a valid level gets 400 and no code
- [x] 3.4 Return `maxLevel` from `OAuthClientsApiController::index()` and add `update()`
  - tdd: yes — `tests/Unit/Controller/OAuthClientsApiControllerTest.php` fails first on the missing method
  - red: `UT --filter OAuthClientsApiControllerTest` → `OAuthClientsApiControllerTest::testChangesTheLevelOfTheUsersOwnGrant` Error: Call to undefined method OCA\Chorus\Controller\OAuthClientsApiController::update()
  - Verify: `UT --filter OAuthClientsApiControllerTest`
  - Acceptance: every scenario of "Change own client's level" except the password and race ones matches a passing test; the attributes are asserted

## 4. Personal settings

- [x] 4.1 Add the level choice to `js/personal-settings.js`, `templates/settings/personal.php` and `css/personal-settings.css`
  - tdd: yes — `tests/Unit/Settings/PersonalTest.php` fails first; there is no JavaScript test runner, so it reads the script's text
  - red: `UT --filter PersonalTest` → `PersonalTest::testTheScriptBuildsTheListWithTextOnly` Failed asserting that the script contains "'PUT'"
  - Verify: `UT --filter PersonalTest`; change a level on the page
  - Acceptance: names stay text; revoking and changing the level go through the one function that asks for the password

## 5. Smoke, docs and changelog

- [x] 5.1 In the OAuth section of `scripts/smoke.sh`, check caps over HTTP: listing and calling, after a refresh, after raising and lowering, and the refusals
  - tdd: no — smoke checks the running app
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes
- [x] 5.2 Describe levels in `README.md` and add an Unreleased entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta spec
- [x] 5.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate cap-oauth-clients --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
