# tables-provider Specification

## Purpose

The Tables provider lets MCP clients read and write rows of the tables and views the signed-in user
can open in Nextcloud Tables. Chorus bundles it under the app id `tables`.

## Requirements

### Requirement: Six tools with honest hints

The provider SHALL publish `list_tables`, `list_columns` and `list_rows` readOnly, `create_row` with `destructive` false, `update_row` destructive and idempotent, and `delete_row` destructive, all with `openWorld` false. No tool SHALL create or change a table, column, view or share.

#### Scenario: Tool list and hints

- **WHEN** a user with the Tables app enabled and a `delete` grant lists tools
- **THEN** the Tables tools are `tables_list_tables`, `tables_list_columns`, `tables_list_rows`, `tables_create_row`, `tables_update_row` and `tables_delete_row`
- **AND** their `[readOnly, destructive]` hints are `list_tables [true, false]`, `list_columns [true, false]`, `list_rows [true, false]`, `create_row [false, false]`, `update_row [false, true]`, `delete_row [false, true]`

### Requirement: Tables and views

`tables_list_tables` SHALL return the tables and views the user can open as `{type, id, title, emoji, description, owner, canRead, canCreate, canUpdate, canDelete}`, where `type` is `table` or `view` and the rights are about rows. A table SHALL add `archived`; a view SHALL add `tableId`, null if the user cannot open that table. Tables and views shared from another server SHALL be left out.

#### Scenario: Only a view

- **GIVEN** a user with whom only the view `Open` of the table `Projects` is shared, to read
- **WHEN** the user calls `tables_list_tables`
- **THEN** `structuredContent.items` holds `Open` alone, with `type` `view`, `tableId` null, `canRead` true and `canUpdate` false

#### Scenario: No tutorial table

- **GIVEN** a user without tables
- **WHEN** the user calls `tables_list_tables` twice
- **THEN** both results are empty and Tables has created no table

### Requirement: Address a table or a view

Every other tool SHALL take exactly one of `tableId` and `viewId`. One that does not exist and one the user cannot open SHALL both give `Not found: table <id>` or `Not found: view <id>`. One shared from another server SHALL give `Not supported: <table or view> <id> is shared from another server`.

#### Scenario: A table of someone else

- **GIVEN** a table 5 that the user cannot open, and no table 6
- **WHEN** the user calls `tables_list_rows` with `tableId` 5, then 6
- **THEN** the errors are `Not found: table 5` and `Not found: table 6`

### Requirement: Columns

`tables_list_columns` SHALL return the columns in display order as `{id, key, title, type, description, mandatory, writable}` plus the limits, default and options of the type, where `key` names the column in a row's values. Through a view it SHALL return the view's columns only.

#### Scenario: Repeated titles

- **GIVEN** a table with a column `Name` and two columns `Note`, 12 and 15
- **WHEN** the user calls `tables_list_columns`
- **THEN** the keys are `Name`, `#12` and `#15`

### Requirement: Rows

`tables_list_rows` SHALL return `{columns, items, nextOffset}` in the order of the table or view: `columns` as `{id, title}`, and each item with `id`, `values` by column key, and `createdBy`, `createdAt`, `lastEditBy` and `lastEditAt`, the dates in ISO 8601 in the user's time zone. It SHALL return at most `limit` rows (1 to 200, default 50) from `offset`, and end a page early after 1 MiB. `nextOffset` SHALL be null on the last page. Values SHALL be marked untrusted.

#### Scenario: Paging

- **GIVEN** a table with three rows
- **WHEN** the user calls `tables_list_rows` with `limit` 2
- **THEN** `items` holds two rows and `nextOffset` is 2
- **AND** the call with `offset` 2 returns the third row and `nextOffset` null

#### Scenario: Every column type

- **GIVEN** a row with text, link, number, date and time, selection, multiple selection, check and user values, and a relation
- **WHEN** the user calls `tables_list_rows`
- **THEN** a link is `{title, url}`, an option `{id, label}`, a check true or false, a user `{type, id, displayName}`, and the relation is the id Tables stores

### Requirement: Values in a write

`tables_create_row` and `tables_update_row` SHALL take `values`, an object by column title or `#<column id>`, and check every value against its column before writing anything. The error SHALL name the column. A null SHALL empty a value, which a mandatory column refuses. A column type Chorus cannot write SHALL be refused.

#### Scenario: A wrong value names its column

- **GIVEN** a column `Due`, 14, of type `datetime/date`
- **WHEN** the user calls `tables_create_row` with `Due` `2026-02-30`
- **THEN** the client gets `Column "Due" (#14) must be a valid YYYY-MM-DD` and no row is created

#### Scenario: An ambiguous title

- **GIVEN** two columns `Note`, 12 and 15
- **WHEN** the user calls `tables_create_row` with a value for `Note`
- **THEN** the client gets `Column title "Note" is ambiguous: use one of #12, #15` and no row is created

#### Scenario: A relation column

- **WHEN** the user calls `tables_update_row` with a value for the relation column `Parent`, 20
- **THEN** the client gets `Column "Parent" (#20) has the type relation, which Chorus can read but not write`

### Requirement: Create, update and delete a row

`tables_create_row` SHALL add a row and `tables_update_row`, with `rowId`, SHALL replace the named values and keep the others; both SHALL return `{columns, id, values}`. `tables_delete_row`, with `rowId`, SHALL delete the row and return `{deleted}`. A row that is not in the table SHALL give `Not found: row <id> in table <id>`.

#### Scenario: Update one value

- **GIVEN** a row with `Name` `Site` and `Note` `one`
- **WHEN** the user calls `tables_update_row` with `Name` `Shop`
- **THEN** the row has `Name` `Shop` and `Note` `one`

#### Scenario: A value Tables keeps

- **GIVEN** a row whose text column `Version` holds `1.0`, which Tables takes as equal to `1`
- **WHEN** the user calls `tables_update_row` with `Version` `1`
- **THEN** the client gets a tool error that names `Version` and says the row keeps its old value

### Requirement: Tables' rights apply

Every tool SHALL act as the signed-in user, however they signed in, and check the right with Tables before it reads or writes. A missing right SHALL give `Not permitted: <read, create, update or delete> rows in <table or view> <id>`. A fault in Tables SHALL NOT be reported as a missing right.

#### Scenario: A read-only view

- **GIVEN** a view 9 shared with the user to read
- **WHEN** the user calls `tables_delete_row` with `viewId` 9 and one of its rows
- **THEN** the client gets `Not permitted: delete rows in view 9` and the row stays

#### Scenario: Token sign-in

- **GIVEN** a client signed in with a Chorus access token of a user who may delete rows in view 9
- **WHEN** it calls `tables_delete_row` with `viewId` 9 and one of its rows
- **THEN** the row is deleted

### Requirement: A view limits rows and columns

Through a view, no tool SHALL read or change a row the view does not show the user, or a column it does not have. Such a row SHALL give `Not found: row <id> in view <id>` and such a column `Not found: column #<id>`. A row's author and dates SHALL be returned only if the view has them as columns. A column the view makes read-only SHALL be refused in a write.

#### Scenario: A row outside the view

- **GIVEN** a user with write rights on view 9 only, and a row 7 of its table that the filter leaves out
- **WHEN** the user calls `tables_update_row` or `tables_delete_row` with `viewId` 9 and `rowId` 7
- **THEN** the client gets `Not found: row 7 in view 9` and the row is unchanged

#### Scenario: A hidden column

- **GIVEN** a column 3 of the table that view 9 does not have
- **WHEN** the user calls `tables_list_rows` with `viewId` 9, then `tables_update_row` with a value for `#3`
- **THEN** no row holds a value for column 3, and the write gives `Not found: column #3`
