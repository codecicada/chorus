# Tasks

## 1. Kind of call

- [x] 1.1 Test in `tests/Unit/Tools/ToolRegistryTest.php` which kind each call gets, then add `lib/Log/CallKind.php` and `ToolCall::kind()`, and store it in `lib/Log/ToolCallLog.php` and `lib/Log/ToolCallStore.php`. Verify: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest'`
  - tdd: yes — a call in the wrong kind would share the wrong limit
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest'` → `testLogsEveryCallOnce with data set "an unknown tool"`: `- 3 => 'rejected'`, `+ 3 => 'change'`
  - Acceptance: a write, a read, a provider's refusal, a broken schema, a refused and an unknown tool each have the kind the spec gives them
- [x] 1.2 Add the column and the index in `lib/Migration/Version002600Date20261228000100.php`. Verify: update a Nextcloud that has entries from before
  - tdd: no — a schema change, checked on a real database
  - Acceptance: old entries have the kind `change`, and new entries are stored

## 2. Limits

- [x] 2.1 Test in `tests/Unit/Log/ToolCallLogTest.php` that the hourly job asks for each limit and the daily job only for the age, then add `lib/BackgroundJob/ToolCallLimits.php`, register it in `appinfo/info.xml`, and apply the limits per client in `ToolCallStore::keepNewest()`. Verify: `./scripts/dev.sh composer test:unit -- --filter ToolCallLogTest`
  - tdd: yes — two jobs share the work, and a limit could go missing between them
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest'` → `testTheHourlyJobAppliesTheLimitOfEachKindOfCall`: `Failed asserting that two arrays are identical.`
  - Acceptance: the tests pass, and the four scenarios on limits hold on a real database

## 3. Texts and end to end

- [x] 3.1 State the limits in `templates/settings/personal.php`, `README.md` and `CHANGELOG.md`. Verify: `./scripts/dev.sh composer test:unit -- --filter PersonalTest`
  - tdd: no — texts
  - Acceptance: no text says that the limit is per user
- [x] 3.2 In `scripts/smoke.sh`, run both jobs. Verify: run it against Nextcloud 34 and 35
  - tdd: no — the smoke test runs the queries on a real server
  - Acceptance: both jobs are registered and run, and entries of today stay

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
