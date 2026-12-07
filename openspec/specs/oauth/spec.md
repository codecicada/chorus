# oauth Specification

## Purpose

OAuth sign-in lets MCP clients that accept only OAuth use Chorus without an app password.
Chorus is its own OAuth 2.1 authorization server, and its tokens work only at the MCP endpoint.

## Requirements

### Requirement: OAuth switch

OAuth SHALL be off unless the boolean app config `oauth_enabled` of `chorus` is true. An admin SHALL switch it on the admin page or with occ. Switching it through the admin API SHALL need a password confirmation in the last 30 minutes (Nextcloud's non-strict password confirmation): a fresh sign-in counts, Basic auth with an app password never does. While it is off, every OAuth route SHALL answer HTTP 404 and the endpoint SHALL accept no Bearer token.

#### Scenario: Off by default

- **GIVEN** `oauth_enabled` was never set
- **WHEN** a client GETs `/index.php/apps/chorus/.well-known/oauth-protected-resource`
- **THEN** the response status is 404

#### Scenario: Admin switches it on

- **GIVEN** admin `root` on the admin page
- **WHEN** `root` turns OAuth on
- **THEN** `oauth_enabled` is true
- **AND** a non-admin who sends the same request gets 403

#### Scenario: Switch without a recent password confirmation

- **GIVEN** admin `root` signed in with Basic auth and an app password
- **WHEN** `root` sends `POST /ocs/v2.php/apps/chorus/api/v1/oauth` with `enabled=true`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and `oauth_enabled` is unchanged

### Requirement: Protected resource metadata

With OAuth on, `GET /index.php/apps/chorus/.well-known/oauth-protected-resource` SHALL return, without sign-in, `resource` (the endpoint's absolute URL), `authorization_servers` (the issuer only), `scopes_supported` `["mcp"]` and `bearer_methods_supported` `["header"]`.

#### Scenario: Metadata

- **GIVEN** OAuth is on
- **WHEN** a client GETs the protected resource metadata
- **THEN** `resource` is the absolute URL of `/index.php/apps/chorus/mcp`
- **AND** `authorization_servers` is `[<issuer>]`, the absolute URL of `/index.php/apps/chorus`

### Requirement: Authorization server metadata

With OAuth on, `GET <issuer>/.well-known/openid-configuration` SHALL return, without sign-in, RFC 8414 metadata: `issuer`, the `authorization_endpoint`, `token_endpoint` and `registration_endpoint` URLs, `response_types_supported` `["code"]`, `grant_types_supported` `["authorization_code", "refresh_token"]`, `code_challenge_methods_supported` `["S256"]`, `token_endpoint_auth_methods_supported` `["none"]` and `scopes_supported` `["mcp"]`.

#### Scenario: PKCE is advertised

- **GIVEN** OAuth is on
- **WHEN** a client GETs `<issuer>/.well-known/openid-configuration`
- **THEN** `issuer` is the issuer
- **AND** `code_challenge_methods_supported` is `["S256"]`
- **AND** `registration_endpoint` is the absolute URL of `/index.php/apps/chorus/oauth/register`

### Requirement: Client registration

`POST /index.php/apps/chorus/oauth/register` SHALL register a public client from RFC 7591 JSON, without sign-in. Each redirect URI SHALL be absolute, without a fragment, and `https` or `http` on `localhost`, `127.0.0.1` or `[::1]`. Chorus SHALL answer 201 with a new `client_id` and the stored metadata, `token_endpoint_auth_method` `none`. Bad metadata SHALL get 400 with `invalid_redirect_uri` or `invalid_client_metadata`.

#### Scenario: Register a client

- **GIVEN** OAuth is on
- **WHEN** a client POSTs `{"client_name": "Desk", "redirect_uris": ["http://127.0.0.1:33418/callback"]}`
- **THEN** the response status is 201
- **AND** the body holds a new `client_id`, `client_name` `Desk` and that redirect URI

#### Scenario: Refused redirect URI

- **WHEN** a client registers the redirect URI `http://example.com/callback`
- **THEN** the response status is 400 with `error` `invalid_redirect_uri`

#### Scenario: Confidential client refused

- **WHEN** a client registers with `token_endpoint_auth_method` `client_secret_basic`
- **THEN** the response status is 400 with `error` `invalid_client_metadata`

### Requirement: Authorization request

`GET /index.php/apps/chorus/oauth/authorize` SHALL need a signed-in Nextcloud user. An unknown `client_id`, or a `redirect_uri` not registered exactly, SHALL get an error page and no redirect. Then a `response_type` other than `code`, a missing `code_challenge`, a method other than `S256`, a `resource` other than the endpoint URL, or a user without Chorus SHALL redirect with the matching error. Otherwise Chorus SHALL show the consent page.

#### Scenario: Consent page

- **GIVEN** OAuth is on and `alice` is signed in, with Chorus enabled
- **WHEN** she opens a valid authorization request from client `Desk`
- **THEN** the page names `Desk` and the redirect host `127.0.0.1`

#### Scenario: Unknown redirect URI

- **WHEN** `alice` opens a request whose `redirect_uri` is not registered for the client
- **THEN** the response status is 400 and nothing redirects

#### Scenario: No PKCE

- **WHEN** `alice` opens a request without `code_challenge`
- **THEN** she is redirected to the redirect URI with `error` `invalid_request` and the request's `state`

#### Scenario: Not signed in

- **WHEN** a browser without a session opens a valid authorization request
- **THEN** it is redirected to the Nextcloud login page, which returns to the request

### Requirement: Consent

The consent form SHALL post with Nextcloud's CSRF token. Approving SHALL redirect to the redirect URI with a `code`, the `state` and `iss` (the issuer). Denying SHALL redirect with `error` `access_denied`. A code SHALL be single-use and expire after 10 minutes.

#### Scenario: Approve

- **WHEN** `alice` approves client `Desk`
- **THEN** she is redirected to `http://127.0.0.1:33418/callback` with a `code`, the request's `state` and `iss`

#### Scenario: Deny

- **WHEN** `alice` denies client `Desk`
- **THEN** she is redirected with `error` `access_denied` and the request's `state`

#### Scenario: Forged approval

- **WHEN** a request posts an approval without a valid CSRF token
- **THEN** no code is issued

### Requirement: Token request

`POST /index.php/apps/chorus/oauth/token` with `grant_type` `authorization_code` SHALL need the code, the same `client_id` and `redirect_uri`, and a `code_verifier` whose S256 hash is the challenge. It SHALL return `access_token`, `token_type` `Bearer`, `expires_in` 3600, `refresh_token` and `scope` `mcp`, with `Cache-Control: no-store`. A bad code or verifier SHALL get 400 `invalid_grant`.

#### Scenario: Exchange a code

- **GIVEN** `alice` approved client `Desk` and the client holds the code
- **WHEN** the client posts the code, its `client_id`, the redirect URI and the right verifier
- **THEN** the response holds an access token for one hour and a refresh token

#### Scenario: Wrong verifier

- **WHEN** the client posts the code with a different `code_verifier`
- **THEN** the response status is 400 with `error` `invalid_grant`

#### Scenario: Code used twice

- **GIVEN** a code was exchanged once
- **WHEN** a client posts it again
- **THEN** the response status is 400 with `error` `invalid_grant`

### Requirement: Refresh

`grant_type` `refresh_token` with the client's `client_id` SHALL return a new access token and a new refresh token, and SHALL end the old refresh token. A refresh token SHALL expire after 30 days.

#### Scenario: Refresh

- **WHEN** client `Desk` posts its refresh token
- **THEN** it gets a new access token and a new refresh token
- **AND** the old refresh token no longer works

#### Scenario: Refresh token reuse

- **GIVEN** a refresh token was already used
- **WHEN** a client posts it again
- **THEN** the response status is 400 with `error` `invalid_grant`
- **AND** every token of that grant stops working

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

### Requirement: List own clients

`GET /ocs/v2.php/apps/chorus/api/v1/oauth/clients` SHALL return, for the signed-in user only, one entry per grant that still holds an unexpired refresh token: `{"grantId", "clientName", "expires"}`, newest `expires` first. `expires` SHALL be the unix time in seconds when the grant's newest refresh token expires. Every user with Chorus SHALL reach it, not only admins, with the CSRF rules of the admin API, whether OAuth is on or off.

#### Scenario: Own clients listed

- **GIVEN** `alice` approved client `Desk` and `bob` approved client `Laptop`
- **WHEN** `alice` sends `GET /api/v1/oauth/clients`
- **THEN** the response holds one entry, with `clientName` `Desk`, a `grantId` and `expires` 30 days after the last token request

#### Scenario: No clients

- **WHEN** a user who approved no client sends `GET /api/v1/oauth/clients`
- **THEN** the response is an empty list

### Requirement: Revoke own client

`DELETE /ocs/v2.php/apps/chorus/api/v1/oauth/clients/{grantId}` SHALL delete every token of that grant when it belongs to the signed-in user, and SHALL need Nextcloud's password confirmation (non-strict). A grant id that is unknown or belongs to another user SHALL get 404 with message `No such MCP client`, changing nothing.

#### Scenario: Revoke a client

- **GIVEN** `alice` approved client `Desk`, which holds an access token
- **WHEN** `alice` confirms her password and sends `DELETE /api/v1/oauth/clients/<grantId of Desk>`
- **THEN** the response status is 200
- **AND** `Desk`'s access token gets 401 at the MCP endpoint and its refresh token gets `invalid_grant`

#### Scenario: Refresh during a revoke

- **GIVEN** client `Desk` is refreshing its tokens
- **WHEN** `alice` revokes `Desk` before the refresh finishes
- **THEN** the refresh gets `invalid_grant` and no token of the grant is left

#### Scenario: Another user's grant

- **GIVEN** `alice` approved client `Desk`
- **WHEN** `bob` sends `DELETE /api/v1/oauth/clients/<grantId of Desk>`
- **THEN** the response is 404 with message `No such MCP client`
- **AND** `Desk`'s tokens still work

#### Scenario: Unknown grant

- **WHEN** `alice` sends `DELETE /api/v1/oauth/clients/nope`
- **THEN** the response is 404 with message `No such MCP client`

#### Scenario: Password not confirmed

- **GIVEN** `alice` signed in to the browser more than 30 minutes ago and has not confirmed her password since
- **WHEN** the page sends the DELETE without a password confirmation
- **THEN** Nextcloud refuses it with 403 and no token is deleted

### Requirement: Personal settings section

Chorus SHALL add a "Chorus" section under Settings → Personal listing the user's clients from "List own clients", with the client name and expiry as text, never as HTML, and a Revoke button each. Revoke SHALL ask for the password through Nextcloud's password confirmation dialog, then send the DELETE. With no clients the page SHALL say `No MCP clients are signed in.`

#### Scenario: Revoke on the page

- **GIVEN** `alice` approved client `Desk`
- **WHEN** she opens Settings → Personal → Chorus, presses Revoke next to `Desk` and confirms her password
- **THEN** `Desk` leaves the list and its tokens stop working

#### Scenario: Empty list

- **WHEN** a user who approved no client opens Settings → Personal → Chorus
- **THEN** the page shows `No MCP clients are signed in.`

#### Scenario: Client name with markup

- **GIVEN** a client registered with the name `<img src=x onerror=alert(1)>`
- **WHEN** a user who approved it opens the section
- **THEN** the name shows as that literal text and no element is created from it
