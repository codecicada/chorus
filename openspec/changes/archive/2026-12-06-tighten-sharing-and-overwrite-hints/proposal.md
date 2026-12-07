# Proposal

- `files_sharing_share` and `files_sharing_update_share` become destructive, so they need the `delete` grant.
- `news_mark_read` keeps `itemIds` only; a new destructive `news_mark_all_read` marks a feed, a folder or everything read.
- One rule decides `destructive` for bundled providers: the tool deletes data, replaces data the client cannot restore with the provider's tools, or hands data to another person.

## Why

Sharing hands files to another person, and bulk marking cannot be undone, yet both need only `write`, and many clients skip confirmation for non-destructive tools.

## Non-goals

- A new grant level.
- Hiding share URLs: `list_shares` stays readOnly and its description warns that link URLs work without signing in.
- Marking untrusted content and outbound tools such as `spreed_send_message` (a separate change).

## Impact

Users with `write` on `files_sharing` lose `share` and `update_share`; users with `write` on `news` lose bulk marking.
