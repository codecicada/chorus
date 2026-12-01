# Proposal

- A bundled `contacts` provider: list address books; search, create, update and delete contacts.
- Plain fields: name, emails, phones, organization, title, note, birthday.
- Public `OCP\Contacts` for everything, plus one internal lookup to find a card to delete.

## Why

Claude lost its contacts tools when the old Nextcloud MCP server was removed.

## What Changes

- `lib/Providers/Contacts/`, registered as app `contacts`; five tools with honest hints.
- Dev stack and package smoke install the Contacts app; smoke round trip; docs.

## Non-goals

- No postal addresses, photos or groups. No system address book (other users).
- No creating or sharing address books.

## Capabilities

### New Capabilities

- `contacts-provider`: the five tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Contacts/`, one line in `RegisterBundledProviders`, tests, dev and CI setup,
smoke test, docs.
