# Design

## Context

`ToolRegistry::catalog()` builds the caller's tool list: it keeps apps the user has enabled, asks
each provider for its tools, checks names and drops cross-app collisions. `listTools()` and
`callTool()` both read that catalog, so a tool missing from it is listed nowhere and a call to it
is refused as `Unknown tool: <name>` without reaching a provider. This is the seam the change
extends.

Today the only gate is "app enabled for the user". A user who has Files can call
`files_delete`. Tools already carry the hints `readOnly` and `destructive`, published as MCP
annotations.

## Decision

1. **Levels.** `none` < `read` < `write` < `delete`, each including the ones below it.
2. **A tool's level comes from its hints.** `readOnly` gives `read` (it overrides `destructive`,
   as for annotations); otherwise `destructive` gives `delete`; otherwise `write`. So
   `files_write`, which can overwrite, needs `delete`. Providers declare nothing new.
3. **Effective grant per user and app.** The user's own grant if set; otherwise the highest grant
   among the user's groups; otherwise the app default if set; otherwise `read`. A user grant can
   raise or lower what the groups give.
4. **Filter in the catalog, after collisions.** `catalog()` drops each tool whose level is above
   the effective grant. The collision check runs first, so whether a public name survives never
   depends on grants. A hidden tool is then refused as unknown by the existing rule.
5. **Providers stay unaware.** `ToolContext` is unchanged. Chorus never calls a provider for a
   tool the caller may not use, so enforcement does not depend on each provider.
6. **Storage.** Table `chorus_grants` (`target_type` `user|group|default`, `target_id`, `app_id`,
   `level`), unique on the first three. Needed by "Effective grant" scenarios; one query per
   request loads the user's rows, their groups' rows and the defaults. Migration
   `Version000100Date20261130000000`; `appinfo/info.xml` rises to `0.2.0` so existing installs
   run it.
7. **Cleanup.** Listeners for `UserDeletedEvent` and `GroupDeletedEvent` delete the target's rows,
   needed by "Grants of deleted users and groups are removed". A user re-created under the same
   id starts at the default.
8. **Admin surface.** `occ chorus:grant:set <app> <level> (--user=|--group=|--default)`,
   `occ chorus:grant:remove <app> (--user=|--group=|--default)`, `occ chorus:grant:list [<app>]
   [--output=json]`. Exactly one target. The app id must match the registry's app id rule; the
   user or group must exist. Needed by the "occ commands" scenarios.
9. **Contract 0.3.0.** The provider API is unchanged, but providers' write and delete tools are
   now hidden by default and hints now decide access. That breaks what providers could count on,
   so the minor version rises.

## Consequences

- A fresh install exposes only read tools until an admin grants more. The smoke test grants
  `admin` `delete` on `files` before it writes.
- Wrong hints are now a security issue, not only a UX one: a delete tool marked neither
  `readOnly` nor `destructive` needs only `write`.
- A model never learns that a tool exists but is not granted. The admin, not the model, is the
  one who can act on that.
- Grants are per app; an admin who wants `files_write` but not `files_delete` cannot express it.

## Alternatives

- **Explicit `level` field on `ToolDefinition`.** Rejected: every provider must set it, and it can
  disagree with the hints that clients already use to ask the user.
- **Default `everything`.** Rejected: keeps destructive tools on for every user of a fresh install.
- **Tool error "missing right" instead of unknown tool.** Rejected: it would list or reveal tools
  the user cannot use, and differs from the disabled-app rule for no gain to the model.
- **`ToolContext` carries the level.** Rejected: each provider would have to enforce it.
- **Users only, or groups only.** Rejected: Nextcloud admins manage by group, and still need a
  per-user exception.
- **User preferences / app config instead of a table.** Rejected: groups have no preference store,
  and one JSON value per app grows with the user count.
- **Admin settings page now.** Deferred: it needs a frontend build; occ covers the model first.
