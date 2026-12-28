# Tasks

## 1. Log before the call

- [x] 1.1 Test in `tests/Unit/Tools/ToolRegistryTest.php` and `tests/Unit/Log/ToolCallLogTest.php` that the entry is there with `started` while the provider runs and is the same entry afterwards. Then add `Outcome::Started`, `ToolCallLog::start()` and `ToolCallStore::finish()`, and call `start()` in `lib/Tools/ToolRegistry.php`. Verify: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest'`
  - tdd: yes — an entry could be missing, doubled or left at `started`
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest|PersonalTest'` → `testACallIsInTheLogBeforeItsProviderRuns`: `Failed asserting that actual size 0 matches expected size 1.`
  - Acceptance: one entry per call in every case, with its final outcome when the call ends, and none left at `started` then
- [x] 1.2 Check on Nextcloud 34 and 35 that a call that does not end keeps its entry. Verify: a throwaway app that stops PHP after `files_write` wrote the file
  - tdd: no — needs a real PHP process that stops
  - Acceptance: the entry has the target and outcome `started`

## 2. Texts

- [x] 2.1 Show `started` as "Not finished" in `templates/settings/personal.php` and `js/tool-calls.js`, and describe it in `README.md` and `CHANGELOG.md`. Verify: `./scripts/dev.sh composer test:unit -- --filter PersonalTest`
  - tdd: yes — an outcome without a label shows its raw value
  - red: `./scripts/dev.sh composer test:unit -- --filter 'ToolRegistryTest|ToolCallLogTest|PersonalTest'` → `testThePageHasALabelForEveryOutcome`: `Failed asserting that '<?php … data-outcome-error=…` contains `data-outcome-started=`
  - Acceptance: every outcome has a label on the page

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
