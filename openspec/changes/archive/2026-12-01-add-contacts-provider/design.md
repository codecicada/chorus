# Design

## ADR 1: Where the provider plugs in

**Context.** Bundled providers register in `RegisterBundledProviders::BUNDLED`, as Files and
Calendar do. Contacts live in the `dav` app; the `contacts` app is their web interface.

**Decision.** A bundled provider in `lib/Providers/Contacts/` under the app id `contacts`. Tools
are published as `contacts_<name>`.

**Consequences.** Only users with the Contacts app enabled see the tools, and grants are set on
`contacts` (scenario "Tool list and hints"). An instance needs the Contacts app installed for the tools to appear.

**Alternatives.** App id `dav`: every user would get the tools, and the name says little.

## ADR 2: `OCP\Contacts`, with permissions checked by Chorus

**Context.** `OCP\Contacts\IManager::getAddressBooksForPrincipal()` lists a user's address books,
and `IAddressBook` searches (`search`), creates and updates (`createOrUpdate`) and deletes
(`delete`). `OCA\DAV\CardDAV\AddressBookImpl` writes straight to the backend and does not check
the address book's ACL.

**Decision.** Use the public API. Before a write, check `IAddressBook::getPermissions()`:
`PERMISSION_CREATE` to create, `PERMISSION_UPDATE` to update or delete.
Skip the system address book (`isSystemAddressBook()`) everywhere (scenarios "List address
books", "Write to a read-only address book").

**Consequences.** Nextcloud maps CardDAV's `{DAV:}write`, which includes removing a card, to
create and update only, and reports no delete permission even to the owner; so delete needs
update, as a CardDAV client would see it. Deletes are permanent: Nextcloud has no trash bin for
contacts.

**Alternatives.** A CardDAV server, as Calendar uses: Nextcloud has no embedded CardDAV server
to reuse.

## ADR 3: One internal lookup for update and delete

**Context.** `IAddressBook::delete()` takes the card's database id, which no public API returns,
and `createOrUpdate()` with an unknown `URI` fails inside the backend.

**Decision.** `CardLookup` calls `OCA\DAV\CardDAV\CardDavBackend::getCard()` (internal, named
in a comment) to check that a card exists and to get its id. The write itself stays on
`IAddressBook` (scenarios "Unknown contact", "Delete a contact").

**Consequences.** Unit tests mock `CardLookup`; the smoke test runs the real backend on 34 and 35.

**Alternatives.** Search the whole address book for the URI: slow, and still no id.

## ADR 4: Plain fields, honest hints

**Context.** Hints set grant levels.

**Decision.** Fields map to vCard: `name` FN, `emails` EMAIL, `phones` TEL, `organization` ORG,
`title` TITLE, `note` NOTE, `birthday` BDAY. Update sets only the fields given; a list replaces
all values of that property; an empty string or list removes it. `update_contact` is
destructive and idempotent, `delete_contact` destructive, `create_contact` no hint
(scenario "Tool list and hints").

**Consequences.** Other vCard properties (addresses, photos, groups) are kept on update.

**Alternatives.** Raw vCard: the model would have to write valid vCard.
