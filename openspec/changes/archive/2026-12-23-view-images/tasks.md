# Tasks

## 1. Contract

- [x] 1.1 In `tests/Unit/Provider/ToolResultTest.php` and `tests/Unit/Tools/ToolRegistryTest.php` cover each scenario of "Image results", then add `image()` and `IMAGE_TYPES` to `lib/Provider/ToolResult.php`, which now holds its content blocks; `ToolRegistry` and `McpServer` do not change
  - tdd: yes — new contract method
  - red: `composer test:unit -- --filter 'ToolResultTest|ToolRegistryTest|CapabilitiesTest'` → `ToolResultTest::testImageResultIsOneBase64ImageBlock` Error: Call to undefined method OCA\Chorus\Provider\ToolResult::image(); for the caption, `ToolResultTest::testACaptionFollowsTheImageAndTheNoticeTheCaption` Failed asserting that two arrays are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'ToolResultTest|ToolRegistryTest'`
  - Acceptance: every scenario of "Image results" matches a passing test, and the existing result tests pass unchanged
- [x] 1.2 Raise `Contract::VERSION` to `0.8.0` in `lib/Provider/Contract.php`
  - tdd: yes — the pinned version in `tests/Unit/CapabilitiesTest.php` fails first
  - red: the command of 1.1 → `CapabilitiesTest::testAdvertisesTheProviderContractVersion` Failed asserting that two strings are identical.
  - Verify: `./scripts/dev.sh composer test:unit -- --filter CapabilitiesTest`
  - Acceptance: `chorus.providerContract` is `0.8.0`

## 2. Files provider

- [x] 2.1 In `tests/Unit/Providers/Files/ImageViewTest.php` cover the `files-provider` delta, and add `files_view_image` to the hint tests in `tests/Unit/Providers/Files/FilesToolProviderTest.php` and `tests/Unit/Tools/BundledHintsTest.php`; then add `lib/Providers/Files/ImageView.php`, and in `lib/Providers/Files/FilesToolProvider.php` inject `OCP\IPreview`, publish `view_image` before `write`, and make `assertCanSeeContent()` public for both tools to share
  - tdd: yes — new tool
  - red: `composer test:unit -- --filter 'ImageViewTest|FilesToolProviderTest|BundledHintsTest'` → `ImageViewTest::testReturnsThePreviewAsAnImage` OCA\Chorus\Provider\InvalidToolArgumentException: Unknown tool: view_image
  - Verify: `./scripts/dev.sh composer test:unit -- --filter 'ImageViewTest|FilesToolProviderTest|BundledHintsTest'`
  - Acceptance: every scenario of the delta matches a passing test

## 3. Smoke, docs and checks

- [x] 3.1 In `scripts/smoke.sh`, after the missing parent folder checks, build a 2000 x 1000 BMP, upload it, and check that `files_view_image` gives a 1024 x 512 PNG followed by the notice
  - tdd: no — integration through Nextcloud's previews
  - Verify: `docker compose up -d && ./scripts/smoke.sh`
  - Acceptance: the new smoke check passes
- [x] 3.2 Docs: `image()` and contract `0.8.0` in `docs/writing-a-provider.md`, the README tools table, and an `Unreleased` entry in `CHANGELOG.md`
  - tdd: no — docs
  - Acceptance: docs match the delta specs
- [x] 3.3 Run `./scripts/dev.sh composer lint`, the whole unit suite and `openspec validate view-images --strict`
  - tdd: no — checks
  - Acceptance: all pass

## Workflow follow-up

- Open the pull request; on verified green, archive the change, then merge on explicit request.
