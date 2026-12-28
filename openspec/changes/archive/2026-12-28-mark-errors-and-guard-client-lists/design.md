# Design

## Context

Seam: `ToolRegistry::run()` for errors, `UserSignInGuard` for the lists.

Both limits were chosen earlier: the specs said that errors are not marked and that the `GET` routes answer app passwords.

## Decision

- Every error text from a provider is marked, whether or not its tool has `untrusted` fields. `files_move` has none, and its errors can name a folder of another user.
- `UserSignInGuard::requireUserToRead()` guards both lists, with the rule of the write routes and the message of the list of tool calls.

## Consequences

- An error result has two text blocks. The first is unchanged.
- A script that reads a list with an app password gets 403. The personal settings page is not affected.

## Alternatives

- Mark only errors of tools with `untrusted` fields: misses `files_move` and `files_copy`.
- Leave names out of error texts: Chorus cannot enforce that for providers of other apps.
- Let a provider mark its own errors: needs a new contract version, and unmarked errors would look safe.
