---
slug: add-per-user-grants
title: Add per-user grants
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), RFC gap 13; README roadmap item 2
---

## Why

RFC-0001 pointed to an RFC-0002 for grants. That RFC was never written, and RFC-0001 also gave
the number RFC-0002 to the `mcp/sdk` decision. Today a user who has an app enabled can call every
tool of that app, including the destructive ones. Write, delete and read rights cannot be set
apart for a user or for an app.

The README roadmap lists per-user grants as the next item after the Files provider: an admin sets
read, write and delete rights per user and per app. The archived design of
`adopt-openspec-for-contract` keeps the matching open question: should `ToolContext` carry the
grant level once grants exist?

## What

- Decide the grant model: which levels, how a tool maps to a level (from its `readOnly` and
  `destructive` hints, or declared separately), and where an admin sets them.
- A new requirement in `provider-contract` for how a grant filters `tools/list` and refuses
  `tools/call`, and, if providers see it, a `MODIFIED` delta of "ToolContext carries the
  signed-in user".
- A security-model note in the spec, since GOVERNANCE.md puts the security model under review.
- A contract version bump if providers can be affected, and a CHANGELOG entry.
- Unit tests for a hidden tool, a refused call, and the default when no grant is set.

## Open questions

- Is the default "everything the app allows", or "read only" until an admin grants more?
- Does a refused call give JSON-RPC `-32602` `Unknown tool`, as a disabled app does, or a tool
  error that says the right is missing?
- Should `ToolContext` carry the level, or should Chorus filter before the provider is called and
  keep providers unaware?
- Group-level grants, or users only?
