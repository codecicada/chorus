# collectives-provider Specification

## Purpose

The Collectives provider lets MCP clients read and write the pages of the signed-in user's
collectives. Chorus bundles it under the app id `collectives`.

## Requirements

### Requirement: Five tools with honest hints

The provider SHALL publish `list_collectives`, `list_pages` and `read_page` readOnly, `create_page` with no hint, and `update_page` destructive and idempotent.

#### Scenario: Tool list and hints

- **WHEN** a user with the Collectives app enabled lists tools
- **THEN** the Collectives tools are `collectives_list_collectives`, `collectives_list_pages`, `collectives_read_page`, `collectives_create_page` and `collectives_update_page`
- **AND** their `[readOnly, destructive]` hints are `list_collectives [true, false]`, `list_pages [true, false]`, `read_page [true, false]`, `create_page [false, false]`, `update_page [false, true]`

### Requirement: Collectives

`collectives_list_collectives` SHALL return the collectives the user is a member of as `{id, name, emoji, canEdit}`.

#### Scenario: List collectives

- **GIVEN** a user in the collective `Handbook`
- **WHEN** the user calls `collectives_list_collectives`
- **THEN** `structuredContent.items` holds `Handbook` with its `id`

### Requirement: Pages

`collectives_list_pages` SHALL require `collectiveId`, take `query`, and return the collective's pages as `{id, title, parentId, emoji, lastUser, modified, size}`, where the landing page has `parentId` `0` and `modified` is ISO 8601 in the user's time zone. With `query` it SHALL keep pages whose title contains it, ignoring case.

#### Scenario: Pages of a collective

- **GIVEN** the collective `Handbook` with a page `Onboarding`
- **WHEN** the user calls `collectives_list_pages` with its id
- **THEN** `structuredContent.items` holds the landing page with `parentId` `0` and `Onboarding` with the landing page's id as `parentId`

#### Scenario: Title filter

- **WHEN** the user calls `collectives_list_pages` with `query` `onboard`
- **THEN** `structuredContent.items` holds `Onboarding` and no page without `onboard` in its title

### Requirement: Read a page

`collectives_read_page` SHALL require `collectiveId` and `pageId` and return the page's fields plus `etag` and `content`, its Markdown.

#### Scenario: Read a page

- **GIVEN** a page whose file holds `# Onboarding\n\nWelcome`
- **WHEN** the user calls `collectives_read_page` with its ids
- **THEN** the result has that `content` and an `etag`

### Requirement: Create a page

`collectives_create_page` SHALL require `collectiveId` and `title`, take `parentId` (default the landing page) and `content`, create the page as the Collectives app does, write `content` into it, and return it with `etag`.

#### Scenario: Create a page with content

- **WHEN** the user calls `collectives_create_page` with title `Runbook` and content `Step one`
- **THEN** `collectives_read_page` of the new page has content `Step one`
- **AND** `collectives_list_pages` lists it under the landing page

### Requirement: Update a page

`collectives_update_page` SHALL require `collectiveId`, `pageId`, `etag` (from `collectives_read_page`) and `content`, replace the page's content, record the user as its last editor, and return the page with its new `etag`. A different current ETag SHALL give `Page changed since it was read: <pageId>`.

#### Scenario: Stale ETag

- **GIVEN** a page read with ETag `e1` and changed since
- **WHEN** the user calls `collectives_update_page` with etag `e1`
- **THEN** the client gets the tool error `Page changed since it was read: <pageId>`
- **AND** the page keeps its content

### Requirement: Collectives' rights apply

Every tool SHALL act as the user with Collectives' own checks. A collective the user is not in SHALL give `Not found: collective <id>`, a page not in the collective `Not found: page <id>`, and a write by a member who may not edit `Not permitted: collective <id>`.

#### Scenario: Read-only member

- **GIVEN** a collective where only moderators may edit, and a user who is a plain member
- **WHEN** the user calls `collectives_create_page` in it
- **THEN** the client gets the tool error `Not permitted: collective <id>`
