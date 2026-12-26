# Proposal

- Users limit a client that signs in with an app password to `read`, `write` or `delete`, as they can for OAuth clients.
- Chorus lists an app password at Settings → Personal → Chorus once it signed in.
- The limit covers Chorus only; the same app password still opens WebDAV.

## Why

Many command-line clients use app passwords, and `cap-oauth-clients` left them out: such a client always gets the user's full grants.

## Non-goals

- A limit by default: app passwords in use and new ones start without one.
- Listing app passwords that never signed in to Chorus: Nextcloud has no public API for that.
- Revoking an app password in Chorus: that is Nextcloud's, under Security.
- A limit per app.

## Impact

A new table, a daily job, two OCS routes, a second list on the personal page.
