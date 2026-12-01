# Design

## ADR 1: Where the provider plugs in

**Context.** Bundled providers register in `RegisterBundledProviders::BUNDLED`; Chorus builds a
provider only for users with its app enabled.

**Decision.** A bundled provider in `lib/Providers/Deck/` under the app id `deck`, tools
published as `deck_<name>`.

**Consequences.** Only users with Deck enabled see the tools, and the dependency on Deck's
classes is safe (scenario "Tool list and hints"). Grants are set on `deck`.

**Alternatives.** Deck's REST API over HTTP from inside Nextcloud: needs the user's credentials.

## ADR 2: Deck's services, named in a comment

**Context.** Deck has no `OCP` API. `OCA\Deck\Service\BoardService::findAll()`,
`StackService::findAll()`, `CardService::find()`, `create()`, `update()`, `reorder()` and
`delete()` (Deck 1.18.7 on VM 100) check Deck's own board permissions for the signed-in user and
throw `NoPermissionException`, `StatusException` or `DoesNotExistException`.

**Decision.** The provider calls these, with a comment naming the internal classes, and maps
their exceptions to tool errors. Unit tests use stubs in `tests/stubs/OCA/Deck/`; the smoke test
runs the real app on 34 and 35 (scenarios "Create a card", "Update a card", "Move a card").

**Consequences.** A Deck release that changes these signatures breaks the provider; CI on 35 runs
a newer Deck than VM 100, so it shows such breaks early. Deck's `delete()` is a soft delete that
Deck can undo.

**Alternatives.** Reading Deck's tables directly: skips its permission checks.

## ADR 3: Partial update re-sends the card

**Context.** `CardService::update()` takes every field and resets done, start date and color when
they are not passed.

**Decision.** `update_card` reads the card, then calls `update()` with the card's current values
for every field it was not given (title, stack, type, owner, description, order, due date, start
date, color) and `archived` only when it changes. `done` goes through `CardService::done()` after
the update: Deck 1.19's validator refuses any `done` value but `null` in `update()`, which clears
it. Deck 1.18 takes `color` as `?string` and 1.19 as `?OptionalNullableValue`; the provider reads
the parameter's type and passes the matching one (scenarios "Update a card", "Mark a card done").

**Consequences.** Fields Chorus does not expose survive an update; the smoke test checks the
description and due date survive a title change. A done card's done time moves to the time of the
update, and Deck may move it to the board's done column, as its own `done()` does.

**Alternatives.** Only `rename()`, `done()` and `archive()`: no way to change a description or due
date.

## ADR 4: Hints

**Decision.** `list_boards` and `list_cards` readOnly; `create_card` and `move_card` no hint (they
add or reorder, nothing is lost); `update_card` destructive and idempotent; `delete_card`
destructive (scenario "Tool list and hints").

**Consequences.** A `write` grant on `deck` can add and move cards but not change or delete them.
