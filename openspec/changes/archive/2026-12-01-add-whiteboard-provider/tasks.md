# Tasks

## 1. Provider

- [x] 1.1 Add `tests/Unit/Providers/Whiteboard/WhiteboardToolProviderTest.php` for: the four tool names, hints and schemas; list (search by MIME type, newest first, fields); read (compact elements, labels folded, arrow ends, deleted and image elements left out, `data` wrapper, empty file, not a whiteboard, not found, not readable); element input (each type, label, text size, arrow binding both sides, unknown `from`/`to`, id clash, missing text); create (refuses an existing path and a wrong extension, writes a board with `elements`, `files` and `scrollToContent`); add elements (stale ETag, recently saved without and with `force`, unknown keys and `{}` survive, bound shape gets a higher `version`). Then add `lib/Providers/Whiteboard/WhiteboardToolProvider.php` (and helpers in that folder); verify with `composer test:unit -- --filter WhiteboardToolProviderTest`
  - tdd: yes — new tools and messages
  - red: `composer test:unit -- --filter WhiteboardToolProviderTest` → `Error: Class "OCA\Chorus\Providers\Whiteboard\WhiteboardToolProvider" not found`. Removing the version bump of a bound shape, the ETag check or the recently-saved check, or decoding the JSON as arrays, each failed a test
  - Acceptance: every scenario of the delta passes at unit level
- [x] 1.2 Add `'whiteboard' => WhiteboardToolProvider::class` to `lib/Tools/BundledProviders.php` and its test; verify with `composer test:unit`
  - tdd: yes — registration is observable behaviour
  - red: `composer test:unit -- --filter BundledProvidersTest` → `Failed asserting that two arrays are identical.`
  - Acceptance: the only line outside `lib/Providers/Whiteboard/` that the provider adds

## 2. Integration

- [x] 2.1 Install Whiteboard in the dev hook, the dev healthcheck and `scripts/smoke-package.sh`; verify with `docker compose up -d --wait` on 34 and 35
  - tdd: no — environment setup
  - Acceptance: Whiteboard is enabled on Nextcloud 34 and 35 in both setups
- [x] 2.2 In `scripts/smoke.sh`, grant `write` on `whiteboard`; create a board with a labelled rectangle, an ellipse and an arrow between them; list it; read it back (label folded, arrow ends); add a text without `force` (refused as recently saved), with `force` (added), and with a stale ETag (refused); check the file is valid JSON with `elements`; delete the board in the cleanup trap; verify with `./scripts/smoke.sh` on 34 and 35 and `./scripts/smoke-package.sh` on 34
  - tdd: no — integration through real files and the Whiteboard app's MIME type
  - Also checked by hand on Nextcloud 35 (Whiteboard 2.1.2, with a JWT secret set): a created board opened in the Whiteboard app with every shape, label, text and arrow, opening did not rewrite the file, and dragging a shape moved its bound arrows. The first try drew arrows centre to centre across the labels; they now run edge to edge
  - Acceptance: every new smoke check passes on Nextcloud 34 and 35
- [x] 2.3 Docs: README provider table, MAINTAINERS.md, `.github/CODEOWNERS`, CHANGELOG `Unreleased`
  - tdd: no — docs
  - Acceptance: the three ownership files name the same folder

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
