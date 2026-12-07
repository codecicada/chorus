# Design

## Context

Chorus OAuth tokens are its own: access tokens live one hour, refresh tokens 30 days, and each refresh issues a new pair. `TokenService::revokeUser()` deletes every code and token of a user; today only the `UserDeletedEvent` listener and `occ chorus:oauth:revoke` call it. A password change, an admin reset and a disable leave the tokens in place. `SignIn` already refuses the access token of a disabled user at the MCP endpoint, but `TokenService::refresh()` does not look at the user, so a disabled user's client keeps getting fresh pairs, which work again once the user is re-enabled.

## Decision

- A listener on `OCP\User\Events\PasswordUpdatedEvent` calls `revokeUser()`. Core fires it for the user's own change, a reset by mail and `occ user:resetpassword`.
- A listener on `OCP\User\Events\UserChangedEvent` calls `revokeUser()` when the feature is `enabled` and the new value is false. Core passes a bool; the listener also accepts `'false'`, `'0'` and `0`, in case a backend passes a stored value.
- Both listeners catch every `\Throwable` and log an error: they never stop the password change or the disable.
- `TokenService` gains `IUserManager`. `refresh()` and `exchangeCode()` look the user up; a user who no longer exists or is disabled gets `invalid_grant`, and nothing is issued. `refresh()` also deletes the grant.

## Consequences

- After a password change every MCP client of the user must ask for consent again. That is the intent: the password change is how a user ends access they no longer trust.
- A token endpoint call costs one user lookup.
- If revocation fails inside a listener, the error is logged and the tokens stay until they expire; the refresh check still stops a disabled user.

## Alternatives

- Check the user only at refresh, without listeners: a disabled user's access token would already fail, but a password change would leave the grant alive for 30 days.
- Store a password-change time and compare it on each use: more state, and no gain over deleting the rows.
- Throw from the listener: it would block a password change because of a Chorus database error.
