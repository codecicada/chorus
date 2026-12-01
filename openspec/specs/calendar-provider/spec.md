# calendar-provider Specification

## Purpose

The Calendar provider lets MCP clients read and change the signed-in user's calendar events and
tasks. Chorus bundles it under the app id `calendar`.

## Requirements

### Requirement: Nine tools with honest hints

The provider SHALL publish nine tools. `list_calendars`, `list_events` and `list_tasks` SHALL be readOnly. `create_event` and `create_task` SHALL have no hint. `update_event` and `update_task` SHALL be destructive and idempotent. `delete_event` and `delete_task` SHALL be destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Calendar app enabled lists tools
- **THEN** the Calendar tools are `calendar_list_calendars`, `calendar_list_events`, `calendar_create_event`, `calendar_update_event`, `calendar_delete_event`, `calendar_list_tasks`, `calendar_create_task`, `calendar_update_task` and `calendar_delete_task`, plus nothing else under `calendar_`
- **AND** their `[readOnly, destructive]` hints are `list_* [true, false]`, `create_* [false, false]`, `update_* [false, true]`, `delete_* [false, true]`

#### Scenario: Write grant

- **GIVEN** a user whose grant on `calendar` is `write`
- **WHEN** the user lists tools
- **THEN** the list holds the `list_*` and `create_*` tools and no `update_*` or `delete_*` tool

### Requirement: The caller's calendars

Every tool SHALL act on the calendars of the calling user's principal, including calendars shared with the user, and SHALL skip calendars in the trash bin. A calendar SHALL be named by its URI, given as `calendar`. An unknown calendar SHALL give the tool error `Not found: calendar <calendar>`. Creating in a calendar that does not take that kind SHALL give the tool error `Calendar does not take events: <calendar>` or `Calendar does not take tasks: <calendar>`.

#### Scenario: List calendars

- **GIVEN** the user has the calendar `personal` and a calendar `team` shared read-only with them
- **WHEN** the user calls `calendar_list_calendars`
- **THEN** `structuredContent.items` holds `{"id": "personal", "name": ..., "color": ..., "writable": true, "shared": false}` and an item for `team` with `writable` `false` and `shared` `true`

#### Scenario: Unknown calendar

- **WHEN** a user calls `calendar_list_events` with calendar `nope`
- **THEN** the client gets the tool error `Not found: calendar nope`

#### Scenario: Calendar that takes no tasks

- **GIVEN** the calendar `personal` takes events only
- **WHEN** a user calls `calendar_create_task` with calendar `personal`
- **THEN** the client gets the tool error `Calendar does not take tasks: personal`

#### Scenario: Write to a read-only calendar

- **WHEN** a user calls `calendar_create_event` with calendar `team`, which is read-only for them
- **THEN** the client gets the tool error `Calendar is read-only: team`
- **AND** nothing is stored

### Requirement: Times are ISO 8601

Time arguments SHALL be ISO 8601: a date-time with an offset (`2026-12-03T14:00:00-05:00`, or `Z`) or a date (`2026-12-03`). A date-time without an offset SHALL be read in the user's time zone. Any other string SHALL give the tool error `<argument> must be an ISO 8601 date or date-time`. Results SHALL give date-times with an offset, and all-day values as dates.

#### Scenario: Not a date

- **WHEN** a user calls `calendar_list_events` with `from` `next week`
- **THEN** the client gets the tool error `from must be an ISO 8601 date or date-time`

### Requirement: Event fields

An event SHALL be returned as `{calendar, id, summary, start, end, allDay, location, description, recurring}`, where `id` is the object's file name and `recurring` says whether it belongs to a recurring series. A series SHALL be updated and deleted as a whole, through its `id`.

#### Scenario: Recurring event

- **GIVEN** a weekly event `Standup` starting Monday 2026-12-07
- **WHEN** a user calls `calendar_list_events` from `2026-12-07` to `2026-12-21`
- **THEN** `structuredContent.items` holds two `Standup` items with the same `id`, `recurring` `true`, and starts on 2026-12-07 and 2026-12-14

### Requirement: List events

`calendar_list_events` SHALL require `from` and `to`, take optional `calendar`, `query` (matched against summary, location and description) and `limit` (1 to 200, default 50), and return at most `limit` events that overlap the range, sorted by start, each occurrence of a recurring event as its own item. In a calendar shared with the user, only events marked public are listed, as in Nextcloud's own search. `to` not after `from` SHALL give the tool error `to must be after from`.

#### Scenario: List events in a range

- **GIVEN** the event `Dentist` on 2026-12-03 from 14:00 to 15:00 in `personal`
- **WHEN** a user calls `calendar_list_events` with `from` `2026-12-03` and `to` `2026-12-04`
- **THEN** `structuredContent.items` holds that event, with `calendar` `personal` and `allDay` `false`

#### Scenario: Empty range

- **WHEN** a user calls `calendar_list_events` with `from` `2026-12-04` and `to` `2026-12-03`
- **THEN** the client gets the tool error `to must be after from`

### Requirement: Create an event

`calendar_create_event` SHALL require `calendar`, `summary` and `start`, and take `end`, `location` and `description`. A date `start` SHALL make an all-day event. Without `end`, a timed event SHALL last one hour and an all-day event one day. `start` and `end` of different kinds SHALL give the tool error `start and end must both be dates or both date-times`, and an `end` not after `start` the tool error `end must be after start`. It SHALL store a new object with a new UID and return the event.

#### Scenario: Create a timed event

- **WHEN** a user calls `calendar_create_event` with calendar `personal`, summary `Dentist` and start `2026-12-03T14:00:00-05:00`
- **THEN** the result is an event with `end` `2026-12-03T15:00:00-05:00` and a new `id`
- **AND** `calendar_list_events` for that day returns it

#### Scenario: Create an all-day event

- **WHEN** a user calls `calendar_create_event` with start `2026-12-24`
- **THEN** the result has `allDay` `true`, `start` `2026-12-24` and `end` `2026-12-25`

#### Scenario: End before start

- **WHEN** a user calls `calendar_create_event` with start `2026-12-03T14:00:00Z` and end `2026-12-03T13:00:00Z`
- **THEN** the client gets the tool error `end must be after start`
- **AND** nothing is stored

### Requirement: Writes go through CalDAV

Updates and deletes SHALL go through Nextcloud's CalDAV server as the calling user, so the calendar's permissions and trash bin apply. A write SHALL use the ETag Chorus read; a mismatch SHALL give the tool error `Changed by someone else, try again: <id>`.

#### Scenario: Changed by someone else

- **GIVEN** another client changes the event between Chorus reading and writing it
- **WHEN** Chorus writes the update
- **THEN** the client gets the tool error `Changed by someone else, try again: <id>`
- **AND** the other client's change stays

### Requirement: Update an event

`calendar_update_event` SHALL require `calendar` and `id`, change only the fields given among `summary`, `start`, `end`, `location` and `description`, keep every other property of the stored object, and return the event. With no field to change, it SHALL give the tool error `Give at least one field to change`. An unknown `id`, or the `id` of a task, SHALL give the tool error `Not found: event <id>`.

#### Scenario: Update an event

- **GIVEN** the event `Dentist` with location `Main St`
- **WHEN** a user calls `calendar_update_event` with its `id` and summary `Dentist (moved)`
- **THEN** the result has summary `Dentist (moved)` and location `Main St`

#### Scenario: Move an event

- **GIVEN** the event `Dentist` from 14:00 to 14:30 on 2026-12-03
- **WHEN** a user calls `calendar_update_event` with its `id` and start `2026-12-04T10:00:00-05:00`
- **THEN** the result has `end` `2026-12-04T10:30:00-05:00`: the duration is kept

#### Scenario: Clear a field

- **WHEN** a user calls `calendar_update_event` with its `id` and location ``
- **THEN** the result has `location` `null`

#### Scenario: Nothing to change

- **WHEN** a user calls `calendar_update_event` with only `calendar` and `id`
- **THEN** the client gets the tool error `Give at least one field to change`

### Requirement: Delete an event

`calendar_delete_event` SHALL require `calendar` and `id`, move the object to the trash bin, and return `{"deleted": "<id>"}`. An unknown `id`, or the `id` of a task, SHALL give the tool error `Not found: event <id>`.

#### Scenario: Delete an event

- **WHEN** a user calls `calendar_delete_event` with the `id` of an event
- **THEN** the result is `{"deleted": "<id>"}`
- **AND** the event is in the calendar trash bin

#### Scenario: Unknown event

- **WHEN** a user calls `calendar_delete_event` with an `id` that does not exist
- **THEN** the client gets the tool error `Not found: event <id>`

### Requirement: List tasks

A task SHALL be returned as `{calendar, id, summary, start, due, priority, completed, description}`, with `priority` 0 (none) to 9. `calendar_list_tasks` SHALL take optional `calendar`, `query`, `includeCompleted` (default `false`) and `limit` (1 to 200, default 50).

#### Scenario: Completed tasks are hidden

- **GIVEN** the completed task `Old chore` and the open task `Buy milk`
- **WHEN** a user calls `calendar_list_tasks`
- **THEN** `structuredContent.items` holds `Buy milk` and not `Old chore`

### Requirement: Create and update tasks

`calendar_create_task` SHALL require `calendar` and `summary`, and take `start`, `due`, `priority` and `description`. `calendar_update_task` SHALL take the same fields plus `completed`, under the rules of `calendar_update_event`. `completed` `true` SHALL set `STATUS:COMPLETED` and `COMPLETED`; `false` SHALL remove them. A `due` before `start` SHALL give the tool error `due must not be before start`. An unknown `id`, or the `id` of an event, SHALL give the tool error `Not found: task <id>`.

#### Scenario: Complete a task

- **GIVEN** the open task `Buy milk`
- **WHEN** a user calls `calendar_update_task` with its `id` and `completed` `true`
- **THEN** the result has `completed` `true`
- **AND** `calendar_list_tasks` without `includeCompleted` no longer returns it

### Requirement: Delete a task

`calendar_delete_task` SHALL behave like `calendar_delete_event`, with the tool error `Not found: task <id>` for an unknown `id` or the `id` of an event.

#### Scenario: Event id on a task tool

- **WHEN** a user calls `calendar_delete_task` with the `id` of an event
- **THEN** the client gets the tool error `Not found: task <id>`
- **AND** the event stays
