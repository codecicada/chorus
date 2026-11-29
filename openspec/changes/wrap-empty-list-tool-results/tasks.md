# Tasks

## 1. ToolResult::list()

- [x] 1.1 Add tests `testListResultIsWrappedInAnObject`, `testEmptyListEncodesItemsAsAnArray` and `testListDropsKeys` to `tests/Unit/Provider/ToolResultTest.php`; verify with `composer test:unit` failing on the missing method
  - tdd: yes — new public behaviour, the tests pin the JSON shape
  - red: `composer test:unit` → `Error: Call to undefined method OCA\Chorus\Provider\ToolResult::list()`
  - Acceptance: the tests cover the "List result", "Empty list result" and "List keys are dropped" scenarios
- [x] 1.2 Add `ToolResult::list(array $items)` to `lib/Provider/ToolResult.php`; verify with `composer test:unit` and `composer lint` passing
  - tdd: yes — makes the tests from 1.1 pass
  - red: `composer test:unit` → `Tests: 57, Assertions: 122, Errors: 3.`
  - Acceptance: `list([])` gives `{"items":[]}` as `structuredContent` and as text; `data([])` still gives `{}` (`testEmptyDataEncodesAsAnObject` unchanged)

## 2. Contract version and docs

- [x] 2.1 Set `Contract::VERSION` to `0.2.0` in `lib/Provider/Contract.php`; verify with `grep -n VERSION lib/Provider/Contract.php`
  - tdd: no — a constant the spec names; no test reads it
  - Acceptance: the OCS capability `chorus.providerContract` reads `0.2.0`
- [x] 2.2 Document `list()` and contract version `0.2.0` in `docs/writing-a-provider.md`; verify with `grep -n "list()\|0.2.0" docs/writing-a-provider.md`
  - tdd: no — documentation only
  - Acceptance: the guide recommends `list()` for list results and names `0.2.0`
- [x] 2.3 Add a CHANGELOG entry under Unreleased, Added; verify by reading `CHANGELOG.md`
  - tdd: no — documentation only
  - Acceptance: the entry names `ToolResult::list()` and contract `0.2.0`
- [x] 2.4 Delete `todo/wrap-empty-list-tool-results.md`; verify with `test ! -e todo/wrap-empty-list-tool-results.md`
  - tdd: no — the brief is consumed by this change
  - Acceptance: the brief is gone

## 3. Integration

- [ ] 3.1 Run `composer test:unit`, `openspec validate wrap-empty-list-tool-results --strict` and `scripts/smoke.sh` against Nextcloud
  - tdd: no — regression check
  - Acceptance: all pass

## Workflow follow-up

- Open the PR.
- Archive after CI is green on the PR head, then verify `openspec/specs/provider-contract/spec.md` holds the new scenarios.
- Merge only when a human asks.
