# Tasks

## 1. Provider

- [x] 1.1 Add `tests/Unit/Providers/Shares/SharesToolProviderTest.php` for: the four tool names, hints and schemas (`shareType` enum `user`, `group`); share fields (full id, type names, permission words, date, link url, no password, paths relative to the user's folder); list shares (`by_me` over every type, `with_me` over user and group, `path` filter, unknown path); share (node from the user's folder, `sharedBy`, default permissions from config with read, file drops create and delete, expiration and note, shared lock taken and released, Nextcloud's exceptions passed through); update share (only given fields, empty expiration clears, ownership); unshare (ownership, unknown id). Then add `lib/Providers/Shares/SharesToolProvider.php`; verify with `composer test:unit -- --filter SharesToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter SharesToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Shares\SharesToolProvider" not found`. Removing the ownership check, the file rule or the read-always rule each failed a test
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.2 Add `'files_sharing' => SharesToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Shares/` that the provider adds

## 2. Integration

- [x] 2.1 In `scripts/smoke.sh`, grant `delete` on `files_sharing`; create a second user and a group over the provisioning API, and a folder with a file; share the folder with the user, list it by me and (as the second user) with me, narrow it, set and clear an expiration, share the file with the group (create and delete dropped), refuse an unknown recipient and a link, refuse the second user's unshare of the first user's share, unshare both; remove the user, group and folder in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through the real share manager
  - Found by the first smoke run: an expiration came back a day early for a user in `America/New_York` (set by the Deck checks), because the provider parsed and printed dates in the server's UTC. Fixed in `fix(shares)`: as `ShareAPIController`, a day in the user's time zone both ways; red: `composer test:unit -- --filter testExpirationIsADayInTheUsersZone` → `Failed asserting that two strings are identical.`
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.2 Docs: README provider table, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
