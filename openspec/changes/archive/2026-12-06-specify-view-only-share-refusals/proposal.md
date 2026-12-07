# Proposal

- Chorus 0.17.3 refuses content of a share whose content the user may not see (download disabled,
  `shareapi_allow_view_without_download` off), as Nextcloud's WebDAV does. The specs do not say so.
- `security-model` states the rule once; `notes-provider`, `whiteboard-provider` and
  `files-provider` give each tool's refusal text.
- Specs only: the code shipped in 0.17.3 (advisory GHSA-q27c-p56r-wr72).

## Why

The fix added tool errors that no spec lists. The spec change waited until the advisory was
published.

## What Changes

- Delta specs for four capabilities. No code change.

## Non-goals

- No new refusal for `files_write`, Collectives or any other tool.
- No change to the refusal texts or to the order of checks.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `security-model`, `notes-provider`, `whiteboard-provider`, `files-provider`.

## Impact

`openspec/specs/` only.
