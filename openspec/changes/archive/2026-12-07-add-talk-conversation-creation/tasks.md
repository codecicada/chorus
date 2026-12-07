# Tasks

## 1. Tool

- [x] 1.1 Add stubs for `OCA\Talk\Config`, `Service\InvitationService`, `Model\InvitationList`, `RoomPresets\DefaultPreset`, `RoomPresets\Forced` and `RoomPresets\Parameter` under `tests/stubs/OCA/Talk/`, and list them in `tests/bootstrap.php`
  - tdd: no — test scaffolding
  - Acceptance: the stubs match the Talk 24.0.8 signatures the provider calls
- [x] 1.2 Declare `create_conversation` in `lib/Providers/Talk/TalkToolProvider.php`, with no hint, `openWorld` true and `name` untrusted, and add its hint row to `tests/Unit/Tools/BundledHintsTest.php`
  - tdd: yes — `TalkToolProviderTest` and `BundledHintsTest` cases for "Creation tool and hints" fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest|BundledHintsTest'` → `Tests: 58, Assertions: 374, Errors: 3, Failures: 10.`
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest|BundledHintsTest'`
  - Acceptance: the tool and its hints are listed
- [x] 1.3 Create a group conversation: creation setting, participant validation before creating, admin defaults and forced settings, members added
  - tdd: yes — `TalkToolProviderTest` cases for "Create a group conversation", "Unknown participant" and "Creation restricted to a group" fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest|BundledHintsTest'` → `Tests: 58, Assertions: 374, Errors: 3, Failures: 10.`
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest`
  - Acceptance: the conversation is returned in the list shape; every refusal creates nothing
- [x] 1.4 Open a one-to-one conversation through `RoomService::createOneToOneConversation()`
  - tdd: yes — `TalkToolProviderTest` cases for "Open a one-to-one conversation twice" and the one-to-one refusals fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest|BundledHintsTest'` → `Tests: 58, Assertions: 374, Errors: 3, Failures: 10.`
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest`
  - Acceptance: an existing one-to-one is reused; a hidden or unknown user is `Not found: user <id>`

## 2. Smoke, docs and checks

- [x] 2.1 In `scripts/smoke.sh`, create a group conversation with the second smoke user and check that they see it; refuse an unknown participant; open a one-to-one twice and compare tokens; delete what was created on cleanup
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 2.2 Add an Unreleased entry to `CHANGELOG.md` and the tool to the Talk list in `README.md`
  - tdd: no — docs
  - Acceptance: matches the delta spec
- [x] 2.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate add-talk-conversation-creation --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
