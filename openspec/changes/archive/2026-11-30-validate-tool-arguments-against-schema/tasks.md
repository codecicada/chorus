# Tasks

## 1. Validator

- [x] 1.1 Add `tests/Unit/Tools/SchemaValidatorTest.php` for argument validation: missing, null required, wrong type, type list, whole float as integer, empty list as object, nested path with index, enum, length in code points, minimum/maximum, minItems/maxItems, extra argument allowed, `additionalProperties: false`, additionalProperties schema, unknown keyword ignored, first violation wins; then add `validate(array $schema, array $arguments): ?string` in `lib/Tools/SchemaValidator.php`; verify with `composer test:unit`
  - tdd: yes — new validation behaviour with exact messages
  - red: `composer test:unit -- --filter SchemaValidatorTest` → `Error: Class "OCA\Chorus\Tools\SchemaValidator" not found` (1.1 and 1.2 were written in one test file, red together)
  - Acceptance: every message in design decision 5 is asserted verbatim
- [x] 1.2 Add tests for schema checking: `"type": 5`, unknown type name, `"required": "x"`, `properties` not an object, negative `minLength`, empty `enum`, `items` not an object, `additionalProperties` a string, nested malformed property; a valid schema with `pattern` passes; then add `check(array $schema): ?string` in the same class; verify with `composer test:unit`
  - tdd: yes — new rejection behaviour
  - red: same run as 1.1 → `Error: Class "OCA\Chorus\Tools\SchemaValidator" not found`
  - Acceptance: each malformed case returns a reason; the valid ones return null

## 2. Registry

- [x] 2.1 Add tests in `tests/Unit/Tools/ToolRegistryTest.php`: a tool with a malformed schema is not listed and one warning names tool and app; a wrong-type call gives the tool error and does not call the provider; a `pattern` keyword does not block a call. Then replace the required-key loop in `ToolRegistry::callTool()` with `SchemaValidator::validate()` and drop malformed schemas in `catalog()`; verify with `composer test:unit`
  - tdd: yes — changes what reaches providers
  - red: `composer test:unit -- --filter ToolRegistryTest` → `ToolRegistryTest::testArgumentsAreValidatedAgainstTheSchemaBeforeTheProvider Failed asserting that two arrays are identical.` (and `testDropsAToolWithAMalformedInputSchema`)
  - Also: `testInvalidArgumentMessageReachesTheClient` now uses an untyped schema, so it still exercises the provider's own `InvalidToolArgumentException`
  - Acceptance: the "Required-argument check" and "Invalid input schemas are dropped" scenarios pass; the existing missing-argument test passes unchanged
- [x] 2.2 Check the Files provider schemas pass `check()` and its spec messages still hold through Chorus: add a test in `tests/Unit/Providers/Files/FilesToolProviderTest.php` that every Files schema checks clean; verify with `composer test:unit`
  - tdd: no — pins that the bundled provider is unaffected; Files keeps its own checks on purpose (design 7)
  - Acceptance: test passes; no Files message changes

## 3. Contract, docs, integration

- [x] 3.1 Set `Contract::VERSION` to `0.4.0` in `lib/Provider/Contract.php` and `docs/writing-a-provider.md`; verify with `composer test:unit`
  - tdd: no — a constant value
  - Acceptance: code and guide state 0.4.0
- [x] 3.2 Replace the "Required arguments" rule in `docs/writing-a-provider.md` with the supported subset, the message forms and what stays the provider's job; tick roadmap item 5 in `README.md`; verify by reading
  - tdd: no — documentation only
  - Acceptance: a provider author can tell which checks Chorus does
- [x] 3.3 Add a `### Changed` entry for contract 0.4.0 in `CHANGELOG.md`; verify by reading
  - tdd: no — documentation only
  - Acceptance: entry names validation, the dropped-schema rule and the version
- [x] 3.4 Add a smoke check in `scripts/smoke.sh`: `files_list` with path `3` gives `path must be a string`; run `composer lint`, `composer test:unit`, `docker compose up -d && ./scripts/smoke.sh`
  - tdd: no — regression check
  - Acceptance: all pass

## Workflow follow-up

- Open the PR. Archive after CI is green on the PR head (removes `todo/validate-tool-arguments-against-schema.md`).
- Merge only when a human asks.
