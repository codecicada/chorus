# Proposal

- Six Tables tools: list tables and views, list columns, list, create, update and delete rows.
- They work on a view as on a table, since a user may have only a view shared with them.
- Creating a row needs `write`; updating or deleting one needs `delete`.

## Why

Structured data in Nextcloud Tables is out of reach for clients.

## What Changes

- A bundled provider in `lib/Providers/Tables/`, on the services of Tables 2.5.0; Tables
  in the development container.

## Non-goals

- No tool creates or changes tables, columns, views or shares.
- No filter or sort arguments.
- No tables or views shared from another server, and no writing of relation columns.

## Capabilities

### New Capabilities

- `tables-provider`: the Tables tools.

### Modified Capabilities

None.

## Impact

`lib/Providers/Tables/`, `lib/Tools/BundledProviders.php`, `tests/`, `scripts/`, `docker/`, docs.
