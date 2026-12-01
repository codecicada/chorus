# Design

## ADR 1: The user's time zone for Deck due dates

**Context.** `DeckToolProvider` parsed `duedate` with `date_create_immutable($value)`, which uses
the server's PHP time zone (UTC on VM 100), and returned Deck's value as is. The Calendar provider
already reads times without an offset in the user's zone through `OCP\IDateTimeZone`.

**Decision.** Inject `OCP\IDateTimeZone`. Parse a `duedate` without an offset (a date, or a
date-time without `Z` or `±hh:mm`) in `getTimeZone(false, $userId)`, and return due dates converted
to that zone (scenarios "Date-only due date", "Due date in the user's zone").

Deck stores the clock time of the `DateTime` it gets, without its zone, and reads it back as UTC
(its web interface sends UTC), so the provider hands Deck the due date converted to UTC.

**Consequences.** The same tool call gives the same day in Deck's web interface as the user meant.
Due dates set before this change keep their stored instant; only how they are shown changes.

**Alternatives.** Store date-only due dates at noon UTC: the day would usually survive, but the
time would be wrong and still depend on the zone.
