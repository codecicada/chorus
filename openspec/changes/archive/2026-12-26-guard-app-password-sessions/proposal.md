# Proposal

- An app password can no longer approve an OAuth client: the authorize page and the approval show an error page instead.
- Every write API of Chorus refuses an app password itself (HTTP 403), also where Nextcloud skips its password confirmation.
- Reads with an app password, and everything a user does in a browser, stay as they are.

## Why

An app password is what a program holds, not what a person proves. Such a program could approve an OAuth client for itself at `delete`. That gives it nothing more today, because app passwords have no limit in Chorus, but would undo a later limit. The specs also promise that an app password never counts as a password confirmation, which some Nextcloud setups break.

## Non-goals

- Limits on app passwords.
- Nextcloud's own APIs.

## Impact

One small class, four controllers. No migration or route.
