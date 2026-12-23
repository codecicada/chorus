# Proposal

- The consent page asks what a client may do at most: `read` (preselected), `write` or `delete`.
- A client's effective level is the lower of the user's grant and this cap, for listing and calling tools, and it survives every refresh.
- Users change a client's level at Settings → Personal → Chorus, after confirming their password.

## Why

Grants apply per user, group and app, so a user cannot hold one client to reading while another may delete.

## Non-goals

- A cap per app: one level per client.
- Caps on app passwords.
- Capping clients that are already connected: they keep working without a cap until the user sets one.

## Impact

A nullable column on two tables, one OCS route, and a new choice on two pages. An approval without a level is refused.
