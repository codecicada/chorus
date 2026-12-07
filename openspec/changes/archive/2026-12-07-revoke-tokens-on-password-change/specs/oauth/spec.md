## ADDED Requirements

### Requirement: Tokens only for enabled users

The token endpoint SHALL answer 400 `invalid_grant` and issue no token when the code or refresh token belongs to a user who is disabled or no longer exists. A refresh token of a disabled user SHALL also end every token of its grant.

#### Scenario: Code of a disabled user

- **GIVEN** client `Desk` holds a code of `alice` and an admin disabled `alice`
- **WHEN** the client posts the code
- **THEN** the response status is 400 with `error` `invalid_grant`
- **AND** no token is issued

#### Scenario: Refresh for a disabled user

- **GIVEN** client `Desk` holds a refresh token of `alice` and `alice` is disabled
- **WHEN** the client posts the refresh token
- **THEN** the response status is 400 with `error` `invalid_grant`
- **AND** no token is issued and every token of that grant stops working

## MODIFIED Requirements

### Requirement: Bearer token at the endpoint

With OAuth on, a valid, unexpired Chorus access token in `Authorization: Bearer` SHALL sign its user in at the MCP endpoint, if the user exists, is enabled and has Chorus enabled. Chorus tokens SHALL work at the MCP endpoint only, not as Nextcloud credentials.

#### Scenario: Call a tool with a token

- **GIVEN** client `Desk` holds an access token of `alice`
- **WHEN** it POSTs `tools/list` with that token
- **THEN** the result holds `alice`'s tools

#### Scenario: Not a Nextcloud credential

- **WHEN** a client sends the access token as Bearer to Nextcloud's WebDAV
- **THEN** the response status is 401

#### Scenario: Expired token

- **WHEN** a client sends an access token older than one hour
- **THEN** the response status is 401

#### Scenario: Disabled user

- **GIVEN** client `Desk` holds an unexpired access token of `alice` and `alice` is disabled
- **WHEN** it POSTs `tools/list` with that token
- **THEN** the response status is 401

### Requirement: Token lifecycle

Deleting a user SHALL delete their codes and tokens. A change or reset of a user's password, and disabling a user, SHALL delete every code and token of the user; a failure to delete them SHALL be logged and SHALL NOT stop the password change or the disable. `occ chorus:oauth:revoke <user>` SHALL delete every code and token of the user. A daily job SHALL delete expired codes and tokens, and clients older than a day with no live code or token.

#### Scenario: Revoke a user's tokens

- **GIVEN** `alice` holds tokens for two clients
- **WHEN** an admin runs `occ chorus:oauth:revoke alice`
- **THEN** neither client's token works

#### Scenario: Deleted user

- **WHEN** user `alice` is deleted
- **THEN** no code or token of `alice` is left

#### Scenario: Password changed

- **GIVEN** `alice` holds tokens for two clients
- **WHEN** `alice` changes her password, or an admin runs `occ user:resetpassword alice`
- **THEN** no code or token of `alice` is left
- **AND** each client's access token gets 401 at the MCP endpoint and its refresh token gets 400 `invalid_grant`

#### Scenario: User disabled

- **GIVEN** `alice` holds tokens for client `Desk`
- **WHEN** an admin disables `alice` and later enables her again
- **THEN** no code or token of `alice` is left
- **AND** `Desk` must ask for consent again

#### Scenario: Revocation fails

- **GIVEN** the Chorus tables cannot be written
- **WHEN** `alice` changes her password
- **THEN** the password change succeeds and the error is logged

#### Scenario: Cleanup

- **GIVEN** a client registered two days ago that never got a token
- **WHEN** the daily job runs
- **THEN** the client is gone
