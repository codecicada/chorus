---
slug: test-specified-untested-behaviour
title: Test specified but untested behaviour
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), "Specified behaviour that no test covers"
---

## Why

The specs written in `adopt-openspec-for-contract` describe what the code does, but some
requirements are true only because the code says so. No test would fail if they stopped being
true, and no spec checker reads code. They drift silently.

## What

Add tests, with no behaviour change:

- **Endpoint** (a `McpController` unit test, or `scripts/smoke.sh`):
  - 403 for an untrusted Origin.
  - 400 for an unsupported `MCP-Protocol-Version`.
  - 400 for a parse error.
  - 405 with `Allow: POST` on GET and DELETE.
  - 202 with an empty body for a notification.
  - The values of `chorus.endpoint` and `chorus.protocolVersions` in the capabilities.
- **Provider contract** (`ToolRegistryTest`, `McpServerTest`):
  - A provider with an invalid app id is ignored and logged.
  - `readOnly` makes `destructiveHint` false.
  - `initialize` and `ping` do not dispatch `RegisterToolProvidersEvent`.
- **Files provider** (`FilesToolProviderTest`):
  - `files_list` output shape, and `Not a folder`.
  - `files_create_folder`, including `Already exists` and the top folder.
  - `Not permitted`.
  - The exact texts of the large-file and binary errors.
  - A path with a NUL byte.

## Open questions

- Tests only, so GOVERNANCE.md asks for a normal pull request, not an OpenSpec change. Keep it as
  a plain PR, or run it through the flow with `skip_specs: true` for the record?
- Should the endpoint get a unit test with a mocked `IRequest`, or only smoke checks? The smoke
  test is the only thing that exercises Nextcloud's middleware.
