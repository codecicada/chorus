# Tasks

## 1. API

- [x] 1.1 Add non-strict `#[PasswordConfirmationRequired]` to `set`, `remove` and `setFallback` in `lib/Controller/GrantsApiController.php`, and assert it (and its absence on `index` and `fallback`) in `tests/Unit/Controller/GrantsApiControllerTest.php`
  - tdd: yes — the attribute test fails before the attribute is added
  - red: `./scripts/dev.sh composer test:unit -- --filter 'GrantsApiControllerTest|OAuthSettingsApiControllerTest'` → `GrantsApiControllerTest::testWritesNeedPasswordConfirmation` Failed asserting that two arrays are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter GrantsApiControllerTest`
  - Acceptance: writes carry the attribute with `strict` false; reads carry none
- [x] 1.2 Add non-strict `#[PasswordConfirmationRequired]` to `update` in `lib/Controller/OAuthSettingsApiController.php`, and assert it (and its absence on `show`) in `tests/Unit/Controller/OAuthSettingsApiControllerTest.php`
  - tdd: yes — the attribute test fails before the attribute is added
  - red: `./scripts/dev.sh composer test:unit -- --filter 'GrantsApiControllerTest|OAuthSettingsApiControllerTest'` → `OAuthSettingsApiControllerTest::testSwitchNeedsPasswordConfirmation` Failed asserting that actual size 0 matches expected size 1.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter OAuthSettingsApiControllerTest`
  - Acceptance: `update` carries the attribute with `strict` false; `show` carries none

## 2. Admin page

- [x] 2.1 In `js/admin-settings.js`, call `OC.PasswordConfirmation.requirePasswordConfirmation` before every non-GET request in `api()`; show the `data-confirm-password` text from `templates/settings/admin.php` when the dialog is missing or cancelled, or the API answers 403 `Password confirmation is required`
  - tdd: no — plain browser script without a JS test setup; checked in the browser on the dev stack
  - Verify: open Settings → Administration → Chorus on the dev stack, change a grant after the confirmation has expired, cancel the dialog
  - Acceptance: the dialog appears; cancelling shows the message and restores the previous value; confirming saves

## 3. Smoke, docs and changelog

- [x] 3.1 In `scripts/smoke.sh`, create an app password for the admin and check that a grant `POST` and `DELETE`, a fallback `POST` and an OAuth `POST` with it get 403 `Password confirmation is required` and change nothing, while a `GET` succeeds
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.2 Add an Unreleased entry to `CHANGELOG.md`: password confirmation on admin writes, app-password Basic auth refused, occ unchanged; in `README.md`, replace the scripted grant-change example (it used an app password) with a list call and point changes to occ
  - tdd: no — docs
  - Acceptance: entry matches the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate confirm-password-for-admin-changes --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
