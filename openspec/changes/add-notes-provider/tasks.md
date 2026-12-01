# Tasks

## 1. Provider

- [x] 1.1 Add stubs `tests/stubs/OCA/Notes/Service/{NotesService,Note,NoteDoesNotExistException,NoteNotWritableException}.php` with the Notes 6.1.1 signatures the provider calls, loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding; each stub names the Notes version it copies
  - Acceptance: PHPUnit can mock `NotesService` and `Note`
- [x] 1.2 Add `tests/Unit/Providers/Notes/NotesToolProviderTest.php` for: the five tool names, hints and schemas; list (query through `search()`, category filter, newest first, limit, no content); read (content, size cap, unknown id); create (title, title from content, category, favorite, nothing to create); update (only given fields, title and category through `setTitleCategory`, no field, read-only, unknown id); delete (deleted id, read-only, unknown id). Then add `lib/Providers/Notes/NotesToolProvider.php`; verify with `composer test:unit -- --filter NotesToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter NotesToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Notes\NotesToolProvider" not found`
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'notes' => NotesToolProvider::class` to `lib/Listener/RegisterBundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter RegisterBundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Notes/` that the provider adds

## 2. Integration

- [x] 2.1 Install the Notes app in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` and `occ app:list | grep notes`
  - tdd: no — environment setup
  - Acceptance: Notes is enabled on Nextcloud 34 and 35 in both setups
- [ ] 2.2 In `scripts/smoke.sh`, grant `delete` on `notes` (removed by the cleanup trap); create a note with a category, find it with `notes_list`, read it, update its content and check the title and category stay, create one from content only and check its title, delete both and check they are gone; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real Notes app
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table and roadmap, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
- After merge: release, upgrade VM 100 (Notes is already installed there), grant `chorus` on `notes`.
