# Tasks

## 1. Research

- [x] 1.1 In the development container, list the search providers (`/ocs/v2.php/search/providers`) and one result of each for Files, Tags, Calendar, Contacts, Notes, Deck, Talk, News, Collectives and the Tasks app; record ids and links in `design.md`
  - tdd: no — research
  - Acceptance: the table in `design.md` names every registered search provider and says where its ids come from

## 2. Provider

- [x] 2.1 Stubs `tests/stubs/OC/Search/{FilterCollection,SearchQuery,SearchComposer}.php` and `tests/stubs/OC/AppFramework/Bootstrap/{Coordinator,RegistrationContext,ServiceRegistration}.php` with Nextcloud 34.0.6's signatures, checked against 35.0.3, loaded in `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding, exercised by 2.2
  - Acceptance: lint passes; each stub names its version
- [x] 2.2 In `tests/Unit/Providers/Search/SearchToolProviderTest.php` cover the delta's scenarios: grouping and ids, the fixed map, external and foreign search providers, grants and enablement, the common refusal, tags needing two grants, a failing search provider, the bounds, pages with dropped hits, a deleted calendar and a withheld note. Then add `lib/Providers/Search/SearchSources.php`, `lib/Providers/Search/UnifiedSearch.php` and `lib/Providers/Search/SearchToolProvider.php`; verify with `composer test:unit`
  - tdd: yes — new tool
  - red: `composer test:unit -- --filter "SearchToolProviderTest|BundledProvidersTest|BundledHintsTest"` → `Tests: 41, Assertions: 14, Errors: 38, Failures: 2.` (`Class "OCA\Chorus\Providers\Search\SearchSources" not found`)
  - Acceptance: the tests pass, and removing the grant check, the enablement check, the external check, the registering-app check, the deleted-calendar check, the withheld-content check or the per-provider catch each fails at least one of them
- [x] 2.3 Register it last in `lib/Tools/BundledProviders.php` under `chorus`, with its row in `tests/Unit/Tools/BundledProvidersTest.php` and `tests/Unit/Tools/BundledHintsTest.php`; verify with `composer test:unit`
  - tdd: yes — the published list changes
  - red: the command of 2.2 → `BundledHintsTest::testBundledToolsKeepTheirHints` `Failed asserting that two arrays are identical.`
  - Acceptance: `chorus_search` is listed readOnly, after every other tool
- [x] 2.4 Call `SearchComposer::getProviders()` with its arguments of Nextcloud 34.0.7 and 35.0.4 (user first) and of 34.0.6 and 35.0.3 (no user), in `lib/Providers/Search/UnifiedSearch.php`, with the stub on the newer signature; verify with `composer test:unit`
  - tdd: yes — the CI smoke test found the changed signature
  - red: `vendor/bin/phpunit --filter SearchToolProviderTest` → `getProviders(): Argument #1 ($user) must be of type OCP\IUser, string given`
  - Acceptance: the smoke test passes on a Nextcloud from before and one from after the change

## 3. Integration and docs

- [x] 3.1 In `scripts/smoke.sh`, before the OAuth section: a file, a note and a Talk message found with their ids; `apps`; grant `none` on Talk; the common refusal; a second user; grant `none` on `chorus`; `chorus_search` in the loop that calls a tool of every provider with an OAuth token; and, with that token, an app limited to a group the user is not in; verify with `./scripts/smoke.sh`
  - tdd: no — integration through Nextcloud's search
  - Acceptance: every new smoke check passes
- [x] 3.2 Docs: README tools table, CHANGELOG `Unreleased`, `MAINTAINERS.md`, `.github/CODEOWNERS`, the description in `appinfo/info.xml`
  - tdd: no — docs
  - Acceptance: each names the Search provider or its tool

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
