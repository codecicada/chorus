# Tasks

## 1. Provider

- [x] 1.1 Add stubs under `tests/stubs/OCA/Talk/` for the Talk 24.0.8 classes the provider calls (`Manager`, `Room`, `Participant`, `Model\Attendee`, `Model\Message`, `Service\ParticipantService`, `Service\RoomService`, `Chat\ChatManager`, `Chat\MessageParser`, `Chat\Notifier`, `Webinary`, `Exceptions\RoomNotFoundException`, `Exceptions\ParticipantNotFoundException`), loaded from `tests/bootstrap.php`; verify with `composer lint`
  - tdd: no — test scaffolding; each stub names the Talk version it copies
  - Acceptance: PHPUnit can mock the services, `Room`, `Participant`, `Attendee` and `Message`
- [x] 1.2 Add `tests/Unit/Providers/Talk/TalkToolProviderTest.php` for: the six tool names, hints and schemas; list conversations (fields, type names, unread, order, federated skipped); list messages (oldest first, `before`, limit, system/deleted/expired skipped, placeholders written out); send (arguments to `sendMessage`, replyTo, unknown replyTo); mark as read; edit and delete (author, moderator, one-to-one, system message, edit age, note-to-self); access errors (unknown token, not a participant, federated, read-only, changelog, no chat permission, lobby). Then add `lib/Providers/Talk/TalkToolProvider.php`; verify with `composer test:unit -- --filter TalkToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter TalkToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Talk\TalkToolProvider" not found`. Mutating the age limit, the one-to-one rule and the message order each failed a test
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.3 Add `'spreed' => TalkToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Talk/` that the provider adds

## 2. Integration

- [ ] 2.1 Install Talk (`spreed`) in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` on 34 and 35
  - tdd: no — environment setup
  - Acceptance: Talk is enabled on Nextcloud 34 and 35 in both setups
- [ ] 2.2 In `scripts/smoke.sh`, grant `delete` on `spreed`; create a group conversation through Talk's OCS API (the tools do not create conversations); list it, send a message, reply to it, list messages and page back with `before`, edit, mark read, delete and check it is gone; check an unknown token's error; delete the conversation in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real Talk app
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [ ] 2.3 Docs: README provider table, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
