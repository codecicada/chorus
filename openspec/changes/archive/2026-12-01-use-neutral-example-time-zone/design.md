# Design

## ADR 1: A neutral example zone

**Context.** The scenarios of "Due dates are in the user's time zone", the Deck unit tests and the
smoke test use one named time zone as the example. The Calendar tests already use
`America/New_York`.

**Decision.** Use `America/New_York` everywhere the Deck example zone appears. It has the same
offset (UTC−05:00) on the dates the examples use, so expected values stay as they are (scenarios
"Date-only due date", "Due date in the user's zone").

**Consequences.** Calendar and Deck examples share one zone. No code changes.

## ADR 2: Archived changes describe Chorus only

**Context.** Some archived changes under `openspec/changes/archive/` mention the deployment their
author upgraded after the merge.

**Decision.** Reword those lines to name the Nextcloud and app versions instead, and drop
"after merge" deployment steps. Archived requirements and scenarios are not touched, apart from
the example zone in `2026-12-01-fix-deck-duedate-timezone`.

**Consequences.** The archive stays a record of what each change specified; deployment belongs
outside this repository.
