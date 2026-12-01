# Tasks

## 1. Provider

- [x] 1.1 Add `tests/Unit/Providers/Contacts/ContactsToolProviderTest.php` for: the five tool names, hints and schemas (`SchemaValidator::check()`); listing address books with a mocked `OCP\Contacts\IManager` (system book skipped, writable from `getPermissions()`); unknown address book; search (properties, limit, sort, field mapping from `search()` arrays); create (properties passed to `createOrUpdate`, read-only refusal, bad birthday); update (only given fields, list replaces, empty removes, unknown id, no field, read-only); delete (id from `CardLookup`, needs update permission, read-only refusal, unknown id). Then add `lib/Providers/Contacts/ContactsToolProvider.php` and `ContactFields.php`; verify with `composer test:unit -- --filter ContactsToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter ContactsToolProviderTest` → `UnknownTypeException: Class or interface "OCA\Chorus\Providers\Contacts\CardLookup" does not exist` (13 errors)
  - Acceptance: every scenario of the delta except the integration-only ones passes at unit level. Found on the dev stack and fixed: `getAddressBooksForPrincipal()` returns nothing for an empty list of URIs, so listing uses `getUserAddressBooks()`; and the owner's address book reports no delete permission, so delete needs update
- [x] 1.2 Add `lib/Providers/Contacts/CardLookup.php` (a class: `find(int $addressBookId, string $uri): ?int`, the card id) over `OCA\DAV\CardDAV\CardDavBackend::getCard()`, with a comment naming the internal class; verify with `composer lint`
  - tdd: no — thin adapter over an internal class; covered by the smoke test in 2.2
  - Acceptance: no other provider file references `OCA\DAV`
- [x] 1.3 Add `'contacts' => ContactsToolProvider::class` to `lib/Listener/RegisterBundledProviders.php` and to `RegisterBundledProvidersTest`; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter RegisterBundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Contacts/` that the provider adds

## 2. Integration

- [x] 2.1 Install the Contacts app in `docker/hooks/post-installation/10-enable-chorus.sh`, `scripts/smoke-package.sh` and the dev healthcheck; verify with `docker compose up -d --wait` and `occ app:list | grep contacts`
  - tdd: no — environment setup
  - Acceptance: Contacts is enabled on Nextcloud 34 and 35 in both setups
- [ ] 2.2 In `scripts/smoke.sh`, grant `delete` on `contacts` (removed by the cleanup trap); list address books; create a contact in `contacts`, find it with `contacts_search`, update its phones, check its other fields stay, delete it and check it is gone; check a bad birthday is refused; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real backend
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table and roadmap, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release, upgrade VM 100 with the Contacts app installed, grant `chorus` on `contacts`.
