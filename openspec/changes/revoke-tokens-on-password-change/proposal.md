# Proposal

- A password change or reset ends every Chorus code and token of the user.
- Disabling a user ends them too, so re-enabling the user does not bring them back.
- The token endpoint issues nothing for a disabled or deleted user, and ends a disabled user's grant.

## Why

A Chorus refresh token lives 30 days and survives a password change, so a leaked token keeps access after the password changes. A disabled user's access token already fails at the MCP endpoint, but refresh still issues new tokens.

## Non-goals

- Nextcloud app passwords and browser sessions: Nextcloud handles those.
- A page where users revoke their own clients (a separate change).

## Impact

Clients of a user whose password changed must ask for consent again. Code: two event listeners and a user check in `TokenService`.
