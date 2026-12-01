# Proposal

- A bundled `calendar` provider: list calendars; list, create, update and delete events and tasks.
- Plain fields in and out (ISO 8601 times); Chorus writes the iCalendar.
- Reads and creates use `OCP\Calendar`; updates and deletes go through Nextcloud's CalDAV server.

## Why

Claude lost its calendar and task tools when the old Nextcloud MCP server was removed.

## What Changes

- `lib/Providers/Calendar/`, registered as app `calendar`; nine tools with honest hints.
- CI and the dev stack install the Calendar app; smoke test round trip; docs.

## Non-goals

- No attendees, so no invitations are sent. No alarms.
- No creating recurring events; a recurring event is listed and changed as one series.
- No creating or sharing calendars. No contacts.

## Capabilities

### New Capabilities

- `calendar-provider`: the nine tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Calendar/`, one line in `RegisterBundledProviders`, tests, dev and CI setup,
smoke test, docs.
