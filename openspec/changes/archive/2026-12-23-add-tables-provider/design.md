# Design

Seam: `lib/Tools/BundledProviders.php`

No new dependency, config key or migration. `RowColumns` serves the scenario "Repeated titles";
`CellValues` serves "Every column type" and "A wrong value names its column".

## ADR 1: Tables' services, named in a comment

**Context.** Tables has no `OCP` API for rows. The app store installs Tables 2.5.0 on Nextcloud 34
and 35 (it supports 33 to 35). Its `TableService`, `ViewService`, `ColumnService`, `RowService` and
`PermissionsService` do what its web interface does. Tables 3.0.0 is in development.

**Decision.** The provider calls these five, with a comment naming them. Unit tests use stubs in
`tests/stubs/OCA/Tables/`; the smoke test runs the real app.

**Consequences.** A release that changes these signatures breaks the provider; CI shows it. Recheck
when Tables 3.0.0 is released.

**Alternatives.** Wait for 3.0.0: no date. Tables' HTTP API: needs the user's credentials.

## ADR 2: Ask PermissionsService first

**Context.** Tables reports a refusal, a missing row and a broken database alike as `InternalError`.
Some methods check the user the service was built with rather than the one passed:
`RowService::find()` and, through a view, `RowService::delete()`.

**Decision.** Each tool resolves its table or view, then its right, then its row, before it reads or
writes, and passes the user id wherever Tables takes one. An `InternalError` after that is a fault,
and stays the generic tool error. For the two methods above the user comes from the session, where
Chorus puts it for a token sign-in too; smoke deletes through a view with an OAuth token (scenarios
"A table of someone else", "Token sign-in").

**Consequences.** If Tables' services were ever built before Chorus signs the user in, those two
calls would refuse, not run as someone else.

**Alternatives.** Read the exception's message: it is not an interface.

## ADR 3: Views are a boundary

**Context.** Through a view, `RowService` limits rows by the view's filter and cells by its columns.
It returns each row's author and dates even when the view does not show them, and skips a value for
a read-only column without an error.

**Decision.** Address views with `viewId`, never through their table. Return only values of the
view's columns, and author and dates only if the view has them as columns. Refuse a hidden or
read-only column. Do not return a view's filter, which Tables itself withholds from recipients
(scenarios "Only a view", "A hidden column", "A row outside the view").

**Consequences.** A row created through a filtered view may not show in it; the description says so.

**Alternatives.** Accept a table id for a view's rows: gives rows the view hides.

## ADR 4: Row values by title, or by `#<id>`

**Context.** Clients think in column titles. Tables makes the title of a new column unique, but not
that of a renamed one, so titles can repeat.

**Decision.** `values` is an object keyed by title. A repeated or empty title, or one that looks like
`#12`, is keyed `#<column id>`. Results list the id of every column once, in `columns`. Writes take
both forms and refuse a repeated title (scenarios "Repeated titles", "An ambiguous title").

**Consequences.** A key changes when a second column gets the same title; the ids do not.

**Alternatives.** A list of `{columnId, title, value}` per row: about three times the text.

## ADR 5: Check values before Tables does

**Context.** `RowService` stores null, or an empty value, when it cannot parse one, and logs a
warning. On update it also compares old and new loosely, so it keeps `1.0` when sent the text `1`,
and a selection's option 0 when sent null.

**Decision.** `CellValues` checks each value against the column's type, limits and options, and
names the column. After an update the provider compares what the row holds with what was sent, and
returns an error for a value Tables kept (scenarios "A wrong value names its column", "A value
Tables keeps").

**Consequences.** A new column type is readable and refused on write until Chorus learns it.
Relation columns are such a type now.

**Alternatives.** Pass values through: silent data loss.

## ADR 6: Hints

**Decision.** `create_row` `destructive: false`; `update_row` destructive and idempotent;
`delete_row` destructive. All `openWorld: false`: Tables notifies other people about a row only if
they turned that on for the table or view.

**Consequences.** `write` on `tables` adds rows; replacing or deleting needs `delete`.
