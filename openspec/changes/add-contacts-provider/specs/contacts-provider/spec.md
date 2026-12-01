# Spec Delta

## Purpose

The Contacts provider lets MCP clients search and change the signed-in user's contacts. Chorus
bundles it under the app id `contacts`.

## ADDED Requirements

### Requirement: Five tools with honest hints

The provider SHALL publish `list_address_books` and `search` readOnly, `create_contact` with no hint, `update_contact` destructive and idempotent, and `delete_contact` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the Contacts app enabled lists tools
- **THEN** the Contacts tools are `contacts_list_address_books`, `contacts_search`, `contacts_create_contact`, `contacts_update_contact` and `contacts_delete_contact`
- **AND** their `[readOnly, destructive]` hints are `list_address_books [true, false]`, `search [true, false]`, `create_contact [false, false]`, `update_contact [false, true]`, `delete_contact [false, true]`

### Requirement: The caller's address books

Every tool SHALL act on the address books of the calling user's principal, including those shared with the user, and SHALL skip the system address book. An address book SHALL be named by its URI, given as `addressBook`. An unknown one SHALL give the tool error `Not found: address book <addressBook>`.

#### Scenario: List address books

- **GIVEN** the user has the address book `contacts` and a read-only shared one `team`
- **WHEN** the user calls `contacts_list_address_books`
- **THEN** `structuredContent.items` holds `{"id": "contacts", "name": ..., "writable": true, "shared": false}` and `team` with `writable` `false` and `shared` `true`
- **AND** the system address book is not listed

#### Scenario: Unknown address book

- **WHEN** a user calls `contacts_search` with addressBook `nope`
- **THEN** the client gets the tool error `Not found: address book nope`

### Requirement: Contact fields

A contact SHALL be returned as `{addressBook, id, name, emails, phones, organization, title, note, birthday}`, where `id` is the card's file name, `emails` and `phones` are lists, and absent values are `null` or `[]`.

#### Scenario: Read a contact

- **GIVEN** a card with `FN:Ada Lovelace`, two `EMAIL` and no `TEL`
- **WHEN** it is returned by any Contacts tool
- **THEN** `name` is `Ada Lovelace`, `emails` holds both addresses and `phones` is `[]`

### Requirement: Search

`contacts_search` SHALL take optional `query` (matched against name, emails, phones, organization and nickname), `addressBook` and `limit` (1 to 200, default 50), and return at most `limit` contacts sorted by name. Without `query` it SHALL return contacts in name order.

#### Scenario: Search by email

- **GIVEN** the contact `Ada Lovelace` with email `ada@example.com`
- **WHEN** a user calls `contacts_search` with query `ada@`
- **THEN** `structuredContent.items` holds that contact

### Requirement: Create a contact

`contacts_create_contact` SHALL require `addressBook` and `name`, take `emails`, `phones`, `organization`, `title`, `note` and `birthday` (an ISO 8601 date), store a new card with a new UID, and return the contact. An address book the user may not add to SHALL give the tool error `Address book is read-only: <addressBook>`.

#### Scenario: Create a contact

- **WHEN** a user calls `contacts_create_contact` with addressBook `contacts`, name `Ada Lovelace` and emails `["ada@example.com"]`
- **THEN** the result has a new `id` and `emails` `["ada@example.com"]`
- **AND** `contacts_search` with query `Lovelace` returns it

#### Scenario: Write to a read-only address book

- **WHEN** a user calls `contacts_create_contact` with addressBook `team`, which is read-only for them
- **THEN** the client gets the tool error `Address book is read-only: team`
- **AND** nothing is stored

#### Scenario: Bad birthday

- **WHEN** a user calls `contacts_create_contact` with birthday `next May`
- **THEN** the client gets the tool error `birthday must be an ISO 8601 date`

### Requirement: Update a contact

`contacts_update_contact` SHALL require `addressBook` and `id`, change only the fields given, keep every other property of the card, and return the contact. A list SHALL replace all values of its property; an empty string or list SHALL remove it. An unknown `id` SHALL give the tool error `Not found: contact <id>`. An address book the user may not update SHALL give `Address book is read-only: <addressBook>`.

#### Scenario: Update a contact

- **GIVEN** the contact `Ada Lovelace` with an `ADR` address and organization `Analytical`
- **WHEN** a user calls `contacts_update_contact` with its `id` and phones `["+1 555 0100"]`
- **THEN** the result has phones `["+1 555 0100"]` and organization `Analytical`
- **AND** the stored card still has its `ADR`

#### Scenario: Nothing to change

- **WHEN** a user calls `contacts_update_contact` with only `addressBook` and `id`
- **THEN** the client gets the tool error `Give at least one field to change`

#### Scenario: Unknown contact

- **WHEN** a user calls `contacts_update_contact` with an `id` that does not exist
- **THEN** the client gets the tool error `Not found: contact <id>`

### Requirement: Delete a contact

`contacts_delete_contact` SHALL require `addressBook` and `id`, delete the card permanently, and return `{"deleted": "<id>"}`. An unknown `id` SHALL give `Not found: contact <id>`. An address book the user may not delete from SHALL give `Not permitted to delete in address book: <addressBook>`.

#### Scenario: Delete a contact

- **WHEN** a user calls `contacts_delete_contact` with the `id` of a contact
- **THEN** the result is `{"deleted": "<id>"}`
- **AND** `contacts_search` no longer returns it
