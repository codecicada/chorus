# Proposal

- Admins grant `none`, `read`, `write` or `delete` per app: to a user, a group, or as default.
- Hints set a tool's level; tools above the caller's grant are hidden and refused as unknown.
- No grant set gives `read`.

## Why

Any user with an app enabled can call all its tools, destructive ones included (roadmap item 2).

## What Changes

- Grant table, resolver, filter in `ToolRegistry`, `occ chorus:grant:*`.
- Contract 0.3.0, CHANGELOG, guide; smoke test grants before writing.

## Non-goals

- No admin settings page yet.
- `ToolContext` unchanged: providers never see grants.
- No per-tool grants. No OAuth scopes.

## Capabilities

### New Capabilities

- `grants`: levels, resolution, filtering, occ commands, cleanup.

### Modified Capabilities

- `provider-contract`: hints set the grant level; contract version.

## Impact

`lib/Tools/ToolRegistry.php`, new `lib/Grants/`, `lib/Command/`, `lib/Migration/`, a listener,
`appinfo/info.xml`, smoke scripts, tests, docs.
