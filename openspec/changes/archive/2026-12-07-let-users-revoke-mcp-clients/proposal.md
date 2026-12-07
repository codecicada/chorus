# Proposal

- `GET /api/v1/oauth/clients` lists the signed-in user's live OAuth consents: grant id, client name, expiry.
- `DELETE /api/v1/oauth/clients/{grantId}` revokes one of them after password confirmation; another user's or an unknown grant gets the same 404.
- A "Chorus" section under Settings → Personal lists the user's MCP clients with a Revoke button each.

## Why

Only an admin can end a user's OAuth tokens (`occ chorus:oauth:revoke`), and only all of them at once. A user who lost a laptop, or approved the wrong client, has no way to cut one client off.

## Non-goals

- Revoking app passwords: Nextcloud's own security settings do that.
- Revoking tokens when the password changes (a separate change).
- Admins revoking one client of another user.

## Impact

New OCS routes for every user, a personal settings section and one store query per page load. No schema change.
