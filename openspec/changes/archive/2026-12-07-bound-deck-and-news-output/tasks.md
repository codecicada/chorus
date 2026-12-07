# Tasks

## 1. Deck

- [x] 1.1 In `lib/Providers/Deck/DeckToolProvider.php`, add the optional `stackId` argument to `list_cards` (refusing a stack not on the board with `Not found: stack <id>`), cap the result at 500 cards and each description at 10,000 characters, return `ToolResult::data(['items' => ..., 'truncated' => ...])`, and say in the description to pass `stackId` to page through a large board
  - tdd: yes — new `DeckToolProviderTest` cases for one stack, an unknown stack, the card cap and the description cap fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'DeckToolProviderTest|NewsToolProviderTest'` → `DeckToolProviderTest::testListCardsRefusesAStackNotOnTheBoard` Failed asserting that false is true.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter DeckToolProviderTest`
  - Acceptance: every scenario of "Boards and cards" and "Bounded card listing" matches a passing test; the `untrusted` list of `list_cards` is unchanged

## 2. News

- [x] 2.1 In `lib/Providers/News/NewsToolProvider.php`, cut the `news_read_item` body to 200,000 characters and add `truncated`
  - tdd: yes — `testReadItemAsPlainTextInTheUsersZone` (expects `truncated` `false`) and a new long-body test fail first
  - red: `./scripts/dev.sh composer test:unit -- --filter 'DeckToolProviderTest|NewsToolProviderTest'` → `NewsToolProviderTest::testReadItemCutsALongBody` Failed asserting that two strings are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter NewsToolProviderTest`
  - Acceptance: every scenario of the modified "Item fields" requirement matches a passing test; `list_items` items have neither `body` nor `truncated`

## 3. Smoke and changelog

- [x] 3.1 In `scripts/smoke.sh`, call `deck_list_cards` with the `stackId` of `Done`, with an unknown `stackId`, and on a card with a 10,050-character description; check `truncated` `false` in the `news_read_item` step
  - tdd: no — the smoke stack runs in CI
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: smoke passes on NC 34 and NC 35
- [x] 3.2 Add an Unreleased entry to `CHANGELOG.md` naming the caps, `stackId` and `truncated`
  - tdd: no — docs
  - Acceptance: the entry matches the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate bound-deck-and-news-output --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
