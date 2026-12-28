# Proposal

- A provider's error text gets a notice that it may hold text by other people.
- Only the user reads the two lists of MCP clients. An app password gets 403.
- `SECURITY.md` names the supported version, and the test Nextcloud listens on `127.0.0.1` only.

## Why

Results carry the notice, but errors can quote the same titles and names. The list of tool calls refuses app passwords, but the lists of clients do not.

## What Changes

- One more text block after a provider's error.
- 403 at both lists for sign-ins that are not the user's own.

## Non-goals

- No notice on Chorus's own error texts.
- No change to the admin API's `GET` routes.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `provider-contract`, `oauth`, `app-clients`.

## Impact

`lib/Tools/`, `lib/Controller/`, docs, compose files.
