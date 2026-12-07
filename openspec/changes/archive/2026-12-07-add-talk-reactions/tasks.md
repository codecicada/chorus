# Tasks

## 1. Stubs

- [x] 1.1 Add a `tests/stubs/OCA/Talk/Chat/ReactionManager.php` stub (`addReactionMessage`, `deleteReactionMessage`, `getReactionsByActorForMessages`), stubs for `ReactionAlreadyExistsException`, `ReactionNotSupportedException`, `ReactionOutOfContextException`, and `PERMISSIONS_REACT` on the `Attendee` stub, matching Talk 24.0.8, the same on 25.0.8
  - tdd: no — test scaffolding
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest` still passes
  - Acceptance: signatures match `custom_apps/spreed/lib/Chat/ReactionManager.php` of Talk 24.0.8 and 25.0.8

## 2. Message fields

- [x] 2.1 In `lib/Providers/Talk/TalkToolProvider.php`, add `reactions` (an object, from `IComment::getReactions()`) and `myReactions` (from `ReactionManager::getReactionsByActorForMessages()`, one call per tool call) to every returned message
  - tdd: yes — `TalkToolProviderTest` cases for "Reactions on a message" and "No reactions" fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest::testAddReaction$'` → TypeError: OCA\Chorus\Providers\Talk\TalkToolProvider::__construct(): Argument #7 ($time) must be of type OCP\AppFramework\Utility\ITimeFactory, MockObject_ReactionManager_1b597378 given
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest`
  - Acceptance: a message with reactions has the counts and the user's emoji; one without has `{}` and `[]` once JSON-encoded

## 3. Reaction tools

- [x] 3.1 Publish `add_reaction` (idempotent, `openWorld` true) and `remove_reaction` (`openWorld` true), with `reaction` `maxLength` 32, and route them in `callTool`
  - tdd: yes — a "Reaction tools and hints" test fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest::testAddReaction$'` → TypeError: OCA\Chorus\Providers\Talk\TalkToolProvider::__construct(): Argument #7 ($time) must be of type OCP\AppFramework\Utility\ITimeFactory, MockObject_ReactionManager_1b597378 given
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest`
  - Acceptance: hints `[false, false, true]` and `[false, false, false]`; both need only `write`
- [x] 3.2 Add and remove through `ReactionManager`, after the checks in "Reactions follow Talk's rules": read-only, lobby, `PERMISSIONS_REACT`, `ChatManager::getComment($room, ...)`, chat verb, `IEmojiHelper::isValidSingleEmoji()`. Map `ReactionAlreadyExistsException` to success, a missing reaction to `Not found: reaction <reaction> on message <id>`, and `ReactionNotSupportedException` to `Not supported: reactions`
  - tdd: yes — a case per scenario of "Add a reaction", "Remove a reaction" and "Reactions follow Talk's rules" fails first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'TalkToolProviderTest::testAddReaction$'` → TypeError: OCA\Chorus\Providers\Talk\TalkToolProvider::__construct(): Argument #7 ($time) must be of type OCP\AppFramework\Utility\ITimeFactory, MockObject_ReactionManager_1b597378 given
  - Verify: `./scripts/dev.sh composer test:unit -- --filter TalkToolProviderTest`
  - Acceptance: every scenario's error text matches exactly; no write happens after a failed check

## 4. Smoke, docs and checks

- [x] 4.1 In `scripts/smoke.sh`, react with 👍, check the listed message, react again, remove it, remove it again, and try `ok`
  - tdd: no — smoke runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 4.2 Add an Unreleased Added entry to `CHANGELOG.md` and the two tools to the Talk tool list in `README.md`
  - tdd: no — docs
  - Acceptance: the entries match the delta spec
- [x] 4.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate add-talk-reactions --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
