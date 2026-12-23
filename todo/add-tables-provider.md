---
slug: add-tables-provider
title: Add a Tables provider
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Structured data in Nextcloud Tables is out of reach for clients.

## What

Seventh of ten planned changes. Needs none of the others.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tools:** `tables_list_tables`, `tables_list_columns`, `tables_list_rows`, `tables_create_row`,
`tables_update_row`, `tables_delete_row`. Views count as tables, since a user may only have a view
shared with them.

**Build:** `lib/Providers/Tables/`, on Tables' `TableService`, `ViewService`, `ColumnService`,
`RowService` and `PermissionsService`. All are internal. Install Tables in the development container.

**Rules the spec must state:**

- Rows use column titles, and also give column ids, because titles can repeat.
- Validate values against the column type and name the bad column in the error.
- Check permission before reading rows. Tables 2.5.0 wraps a refusal in a general `InternalError`,
  so the exception alone cannot tell "not allowed" from "broken".
- Cap rows per call and offer paging.
- Updating or deleting a row needs `delete`. Creating one needs `write`.

**Main risk:** Tables 3.0.0 is in development, so its services may change. Test against 2.5.0 and
recheck before release.

**Not included:** creating or changing tables, columns, views and shares.

## Open questions

- Build on Tables 2.5.0 now, or wait for 3.0.0?
