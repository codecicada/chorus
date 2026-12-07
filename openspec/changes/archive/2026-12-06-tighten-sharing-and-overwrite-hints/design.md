# Design

## Context

A tool's grant level follows from its hints (provider-contract, "Hints set the grant level"): `readOnly` gives `read`, `destructive` gives `delete`, else `write`. Bundled providers set `destructive` on every content update (`files_write`, `notes_update`, `*_update_*`), but not on sharing, which hands data to another person, nor on `news_mark_read`, whose feed, folder and `all` forms wipe unread flags that no tool can restore. News renames and moves stay restorable from what `news_list_feeds` returns.

## Decision

- Write the rule once, in `security-model`: a bundled provider sets `destructive` when a tool deletes data, replaces data the client cannot restore with the provider's own tools, or hands data to another person. The provider guide (`docs/writing-a-provider.md`, "Annotations") gives the same rule to app authors as advice.
- `SharesToolProvider`: `share` and `update_share` get `destructive: true`; `update_share` keeps `idempotent`. The seam is the `ToolDefinition` hints, no new code path.
- `NewsToolProvider`: `news_mark_read` takes `itemIds` only (restorable with `news_mark_unread`). `news_mark_all_read` takes exactly one of `feedId`, `folderId` and `all`, plus the `newestItemId` ceiling, and is destructive and idempotent. A `news_mark_read` call with `feedId`, `folderId` or `all` gets an error naming `news_mark_all_read`, so a client learns the new tool.
- `news_add_feed` keeps purging feeds deleted more than 10 minutes ago, as News's own API does; the spec now says so.

## Consequences

- Breaking for grants: a user or group with `write` on `files_sharing` loses `share` and `update_share`, and one with `write` on `news` loses bulk marking, until an admin raises the grant to `delete`. The changelog says so.
- No migration, no contract version change: hints and `ToolDefinition` are unchanged.

## Alternatives

- A fifth grant level for sharing: more surface (grants API, settings page, occ) for one provider.
- Making all of `news_mark_read` destructive: takes single-item marking away from `write` users.
- Destructive for any overwrite, renames included: blocks restorable edits at `write` for no gain.
- Returning share URLs only with `write`: output that depends on the grant, a new pattern; at `read` no outbound tool exists.
