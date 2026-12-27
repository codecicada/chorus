# Tasks

`UT` below is `./scripts/dev.sh composer test:unit --`. The red lines were taken with the named file missing, put back to its state on `main`, or changed as described.

## 1. Contract

- [x] 1.1 Add `loggedArguments` to `lib/Provider/ToolDefinition.php`, raise `Contract::VERSION` to 0.9.0, and drop a tool with an invalid list in `lib/Tools/ToolRegistry.php`
  - tdd: yes — `ToolRegistryTest` and `CapabilitiesTest` fail first
  - red: `UT --filter testDropsAToolWithInvalidLogged` → `testDropsAToolWithInvalidLoggedArguments with data set "not in the schema"` Failed asserting that two arrays are identical
  - Verify: `UT --filter 'ToolRegistryTest|CapabilitiesTest'`
  - Acceptance: a name outside the schema, an empty or non-text name, and a map drop the tool with one warning
- [x] 1.2 Name the logged arguments of every bundled tool in `lib/Providers/*/*ToolProvider.php`
  - tdd: yes — `tests/Unit/Tools/BundledLoggedArgumentsTest.php` fails first
  - red: `UT --filter BundledLoggedArgumentsTest` → `testBundledToolsLogTheseArguments` Failed asserting that two arrays are identical. With `url` added to `news_add_feed` by mistake, `testNothingElseIsKept` fails in 3 of 4 data sets: the entries contain the marker
  - Verify: `UT --filter BundledLoggedArgumentsTest`
  - Acceptance: a marker in every other argument of all 97 tools, in results, in error texts, in arguments of the wrong type and in an unknown name is in no entry and no audit event

## 2. Recording

- [x] 2.1 Add `lib/Log/LoggedValues.php`
  - tdd: yes — `tests/Unit/Log/LoggedValuesTest.php` fails first
  - red: `UT --filter LoggedValuesTest` → Error: Class "OCA\Chorus\Log\LoggedValues" not found. With `substr` for `mb_substr`, "201 characters of several bytes" fails
  - Verify: `UT --filter LoggedValuesTest`
  - Acceptance: texts are cut by character; control characters and direction marks go; nested values are left out
- [x] 2.2 Add the token to `lib/Mcp/Caller.php`, pass it from `lib/Mcp/SignIn.php`, and add `lib/Log/{CallingClient,ClientFinder}.php`
  - tdd: yes — `SignInTest` and `tests/Unit/Log/ClientFinderTest.php` fail first
  - red: `UT --filter SignInTest` → `testTheCallerKnowsItsTokenForTheRequestOnly` Failed asserting that null is identical to 'alice'
  - Verify: `UT --filter 'SignInTest|ClientFinderTest'`
  - Acceptance: the token is known for the request only; an app password that cannot be read is reported without its value
- [x] 2.3 Add the migration, `lib/Log/{ToolCallStore,ToolCall,Outcome,ToolCallLog}.php`, and record in `ToolRegistry::callTool()`
  - tdd: yes — `ToolRegistryTest` and `tests/Unit/Log/ToolCallLogTest.php` fail first
  - red: `UT --filter testLogs` → `testLogsEveryCallOnce with data set "a result"` Failed asserting that two arrays are identical
  - Verify: `UT --filter 'ToolRegistryTest|ToolCallLogTest'`
  - Acceptance: one entry for each way a call can end; a failed write changes nothing for the client; the audit event has no target
- [x] 2.4 Write entries that find a transaction open after the controller has returned, in `lib/Log/WaitingCallsMiddleware.php`
  - tdd: yes — `ToolCallLogTest::testACallThatLeavesATransactionOpenIsWrittenAfterTheController` fails first
  - red: `UT --filter testACallThatLeavesATransactionOpen` → with the check in `record()` taken out, both data sets fail: `Cannot log a call of tool {tool}` was not expected to be called. Without the rollback, "still open" fails the same way
  - Verify: `UT --filter ToolCallLogTest`; call a tool that leaves a transaction open on a running Nextcloud
  - Acceptance: the entry is stored on Nextcloud 34 and 35, also with two nested transactions; no rollback happens while the controller runs

## 3. Retention and reading

- [x] 3.1 Add `lib/BackgroundJob/ToolCallCleanup.php` and `lib/Listener/RemoveToolCallsOfDeletedUser.php`; register them in `appinfo/info.xml` and `lib/AppInfo/Application.php`
  - tdd: yes — `ToolCallLogTest` fails first on the missing classes
  - red: `UT --filter testTheDailyJob` → Error: Class "OCA\Chorus\BackgroundJob\ToolCallCleanup" not found
  - Verify: `UT --filter ToolCallLogTest`; run the job on an instance with more than 10,000 entries
  - Acceptance: both limits hold per user; a deleted user leaves no entry
- [x] 3.2 Add `lib/Controller/ToolCallsApiController.php`
  - tdd: yes — `tests/Unit/Controller/ToolCallsApiControllerTest.php` fails first
  - red: `UT --filter testRefusesAnAppPassword` with the check taken out → Failed asserting that exception of type "OCP\AppFramework\OCS\OCSForbiddenException" is thrown. `testRefusesAnyBearerToken` fails the same way without its check
  - Verify: `UT --filter ToolCallsApiControllerTest`
  - Acceptance: own entries only, paged; an app password or Bearer token gets 403; the only route is a GET
- [x] 3.3 Add the section to `templates/settings/personal.php` with `js/tool-calls.js` and `css/tool-calls.css`
  - tdd: yes — `tests/Unit/Settings/PersonalTest.php` fails first; there is no JavaScript test runner, so it reads the script's text
  - red: `UT --filter PersonalTest` → `testTheToolCallsComeLastAndSayWhatIsKept` Failed asserting that two strings are identical
  - Verify: `UT --filter PersonalTest`; open the page at desktop and phone width, light and dark
  - Acceptance: every value is text; Show more loads the next page and goes away on the last

## 4. Smoke, docs and changelog

- [x] 4.1 Check the log over HTTP in `scripts/smoke.sh`, after "one tool of every provider"
  - tdd: no — smoke checks the running app
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes
- [x] 4.2 Describe the log in `README.md`, `loggedArguments` in `docs/writing-a-provider.md`, and add an Unreleased entry to `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta specs
- [x] 4.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate add-tool-call-log --type change --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change and remove `todo/add-tool-call-log.md`, then merge on explicit request.
