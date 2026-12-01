# Design

## ADR 1: Where the provider plugs in

**Context.** Chorus collects providers through `RegisterToolProvidersEvent`, and bundled ones
through `RegisterBundledProviders::BUNDLED`. Calendar data lives in the `dav` app, which every
instance has; the `calendar` app is the web interface for it.

**Decision.** A bundled provider in `lib/Providers/Calendar/`, registered under the app id
`calendar` (one line in `RegisterBundledProviders`). Tools are published as `calendar_<name>`.

**Consequences.** Only users with the Calendar app enabled see the tools, and admins grant them
with `occ chorus:grant:set calendar ...` (scenario "Tool list and hints"). When the Calendar app
ships its own provider, it replaces this one.

**Alternatives.** App id `dav`: every user would get the tools, also without the Calendar app,
and the name says little to an admin or a model.

## ADR 2: Reads and creates through `OCP\Calendar`

**Context.** `OCP\Calendar\IManager` lists a principal's calendars (`getCalendarsForPrincipal`)
and searches them (`newQuery`, `searchForPrincipal`, with a type, a time range and a pattern).
`ICreateFromString::createFromString()` stores a new object through the CalDAV server, so the
calendar's permissions apply.

**Decision.** `calendar_list_calendars`, `calendar_list_events` and `calendar_list_tasks` use
`IManager`. `calendar_create_event` and `calendar_create_task` use `createFromString()` with a
new `<uuid>.ics` name. Writability comes from `ICalendarIsWritable`; deleted calendars
(`isDeleted()`) are skipped (scenarios "List calendars", "Write to a read-only calendar").

**Consequences.** No dependency on internal classes for reads and creates. The search
expands recurring events in the range into occurrences and returns parsed properties, not
iCalendar text, so `list_events` returns occurrences with `recurring` instead of the RRULE, and
the mapper reads those parsed properties. In calendars shared with the user, the search returns
only public events (scenario "Recurring event").

**Alternatives.** `CalDavBackend` for everything: internal, and it skips the CalDAV
permission checks.

## ADR 3: Updates and deletes through the embedded CalDAV server

**Context.** `OCP\Calendar` has no update or delete. AGENTS.md allows an internal class where no
public API exists, named in a comment.

**Decision.** A small gateway, `CalDavGateway`, runs `GET`, `PUT` (with `If-Match`) and `DELETE`
requests as the calling user on `OCA\DAV\CalDAV\EmbeddedCalDavServer` (internal, named in a
comment), with `invokeMethod()`. The provider depends on the gateway's interface, so unit tests
mock it (scenarios "Update an event", "Delete an event", "Changed by someone else").

**Consequences.** A write behaves like one from a CalDAV client: shared-calendar permissions,
the trash bin, and change notifications apply. The internal class can change between Nextcloud
majors; the smoke test on 34 and 35 catches that.

**Alternatives.** `CalDavBackend::updateCalendarObject`/`deleteCalendarObject`: skips the ACL,
so Chorus would re-check shared-calendar rights itself, and the trash bin and scheduling would
not run. Read and create only: leaves the model unable to fix a mistake.

## ADR 4: Plain fields, honest hints

**Context.** Grants come from hints: `readOnly` needs `read`, `destructive` needs `delete`,
anything else `write`.

**Decision.** Tools take and return plain fields (`summary`, `start`, `end`, `location`,
`description`; for tasks `due`, `priority`, `completed`). Times are ISO 8601 with an offset, or
a date; a date `start` makes an all-day event, and results say so in `allDay`. The provider writes the iCalendar with `sabre/vobject`,
which Nextcloud ships. Update changes only the fields given, and is `destructive` and
`idempotent`, like `files_write`, because it overwrites values; create has no hint; delete is
`destructive` (scenario "Tool list and hints").

**Consequences.** A `write` grant on `calendar` allows creating but not changing or deleting.
An update of a recurring event changes the whole series. Attendees and alarms are out of scope,
so no invitation is ever sent by these tools.

**Alternatives.** Raw iCalendar in and out: full power, but the model must write valid
iCalendar, and attendees would send email.
