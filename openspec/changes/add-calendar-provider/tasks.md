# Tasks

## 1. Values

- [x] 1.1 Add `sabre/vobject: ^4.5` to `composer.json` require-dev (Nextcloud 34 ships 4.5.6; the package does not bundle it). Add `tests/Unit/Providers/Calendar/TimeValueTest.php` for: date-time with offset, with `Z`, without offset (read in the given time zone), date, and a bad string giving `<argument> must be an ISO 8601 date or date-time`; then add `lib/Providers/Calendar/TimeValue.php`; verify with `composer test:unit -- --filter TimeValueTest`
  - tdd: yes — new parsing rule with an exact message
  - red: `composer test:unit -- --filter TimeValueTest` → `Error: Class "OCA\Chorus\Providers\Calendar\TimeValue" not found`
  - Acceptance: the "Not a date" scenario passes at unit level; results format date-times with an offset and dates as `YYYY-MM-DD`
- [x] 1.2 Add `tests/Unit/Providers/Calendar/ComponentMapperTest.php` for: event fields from a VEVENT (timed, all-day, with RRULE); task fields from a VTODO (priority, completed); a new VEVENT and VTODO from fields (new UID, default end of one hour or one day); a partial update that keeps every other property; `completed` true and false; then add `lib/Providers/Calendar/ComponentMapper.php` on `Sabre\VObject`; verify with `composer test:unit -- --filter ComponentMapperTest`
  - tdd: yes — new mapping between fields and iCalendar
  - red: `composer test:unit -- --filter ComponentMapperTest` → `Error: Class "OCA\Chorus\Providers\Calendar\ComponentMapper" not found`
  - Acceptance: "Create a timed event", "Create an all-day event", "Update an event" and "Complete a task" hold for the mapper alone

## 2. Provider

- [x] 2.1 Add `tests/Unit/Providers/Calendar/CalendarToolProviderTest.php` checking the nine tool names, their hints and that each schema passes `SchemaValidator::check()`; then add `lib/Providers/Calendar/CalendarToolProvider.php` with `getTools()`; verify with `composer test:unit -- --filter CalendarToolProviderTest`
  - tdd: yes — new published tools
  - red: `composer test:unit -- --filter CalendarToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Calendar\CalendarToolProvider" not found` (one red run for 2.1 to 2.4 and 2.6: the tests were written together, then the provider; the run was taken with the provider moved aside)
  - Acceptance: "Tool list and hints"; the `write` grant view holds only the `list_*` and `create_*` tools (`testAWriteGrantAllowsListingAndCreatingOnly`, with `Level::forTool`)
- [x] 2.2 Add tests for `calendar_list_calendars` with a mocked `OCP\Calendar\IManager` returning calendars that implement `ICalendarIsWritable`, `ICalendarIsShared`, one with `isDeleted()` true; then implement it; verify with the same filter
  - tdd: yes — new tool behaviour
  - Acceptance: "List calendars"; the deleted calendar is not listed
- [x] 2.3 Add tests for `calendar_list_events` and `calendar_list_tasks` with a mocked `ICalendarQuery`: type `VEVENT`/`VTODO`, time range, pattern, limit, calendar filter, unknown calendar, `to must be after from`, completed tasks hidden by default; then implement both; verify with the same filter
  - tdd: yes — new tool behaviour
  - Acceptance: "List events in a range", "Empty range", "Unknown calendar"
- [x] 2.4 Add tests for `calendar_create_event` and `calendar_create_task` with a mocked `ICreateFromString` (name `<uuid>.ics`, valid iCalendar) and a read-only calendar refusal; then implement both; verify with the same filter
  - tdd: yes — new tool behaviour
  - Acceptance: "Create a timed event", "Create an all-day event", "Write to a read-only calendar" (nothing stored)
- [x] 2.5 Add `lib/Providers/Calendar/CalDavGateway.php` (a class, so the container builds it and tests mock it: `get`, `put` with `If-Match`, `delete`, each returning a status and, for `get`, the data and ETag), which runs those requests as the user on `OCA\DAV\CalDAV\EmbeddedCalDavServer` via `invokeMethod()`, with a comment naming the internal class; verify with `composer lint`
  - tdd: no — thin adapter over an internal class; covered by the smoke test in 3.2 on Nextcloud 34 and 35
  - Acceptance: no other provider file references `OCA\DAV`
- [x] 2.6 Add tests for `calendar_update_event`, `calendar_update_task`, `calendar_delete_event` and `calendar_delete_task` with a mocked `CalDavGateway`: partial update, no field (`Give at least one field to change`), 412 (`Changed by someone else, try again: <id>`), 404 and wrong component (`Not found: event <id>` / `Not found: task <id>`), delete result; then implement them; verify with the same filter
  - tdd: yes — new tool behaviour
  - Acceptance: "Update an event", "Changed by someone else", "Delete an event", "Unknown event", "Complete a task", "Event id on a task tool"
- [x] 2.7 Add `'calendar' => CalendarToolProvider::class` to `lib/Listener/RegisterBundledProviders.php`, with a test that `BUNDLED` holds it; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter RegisterBundledProvidersTest` → `1) ...RegisterBundledProvidersTest::testRegistersEveryBundledProvider Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Calendar/` that the provider adds

## 3. Integration

- [x] 3.1 Install the Calendar app in `docker/hooks/post-installation/` (`occ app:install calendar`) and in the package smoke setup (`docker-compose.package.yml` or `scripts/smoke-package.sh`); verify with `docker compose up -d --wait` and `occ app:list | grep calendar`
  - tdd: no — environment setup
  - Acceptance: Calendar is enabled on Nextcloud 34 and 35 in both setups. The dev compose file hands `custom_apps` to `www-data` before the entrypoint, because Docker creates it as root for the Chorus mounts and the app store install failed with `Cannot write into "apps" directory`
- [ ] 3.2 In `scripts/smoke.sh`, grant `delete` on `calendar` to the user (removed by the cleanup trap); list calendars; create a timed event in `personal`, find it with `list_events`, update its summary, delete it, and check it is gone; create a task, complete it, check `list_tasks` hides it, delete it; check a bad `from` gives the ISO 8601 error; verify with `./scripts/smoke.sh` and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real CalDAV server
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 3.3 Docs: a Calendar row in the README provider table, MAINTAINERS.md and `.github/CODEOWNERS` entries for `lib/Providers/Calendar/`, a CHANGELOG `Unreleased` entry; verify by reading the rendered tables
  - tdd: no — docs
  - Acceptance: the three files name the same folder and maintainers

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release, upgrade VM 100, and grant the `chorus` group on `calendar` (plan phase 3).
