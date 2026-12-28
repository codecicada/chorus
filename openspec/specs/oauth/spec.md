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

With OAuth on, `GET <issuer>/.well-known/openid-configuration` SHALL return, without sign-in, RFC 8414 metadata: `issuer`, the endpoint URLs, `response_types_supported` `["code"]`, `grant_types_supported` `["authorization_code", "refresh_token"]`, `code_challenge_methods_supported` `["S256"]`, `token_endpoint_auth_methods_supported` `["none"]`, `scopes_supported` `["mcp"]` and `client_id_metadata_document_supported` `true`.

#### Scenario: PKCE is advertised

- **GIVEN** OAuth is on
- **WHEN** a client GETs `<issuer>/.well-known/openid-configuration`
- **THEN** `issuer` is the issuer
- **AND** `code_challenge_methods_supported` is `["S256"]`
- **AND** `registration_endpoint` is the absolute URL of `/index.php/apps/chorus/oauth/register`
- **AND** `client_id_metadata_document_supported` is `true`

### Requirement: Client registration

While registration is on, `POST /index.php/apps/chorus/oauth/register` SHALL register a public client from RFC 7591 JSON, without sign-in. Each redirect URI SHALL be absolute, without a fragment, and `https` or `http` on `localhost`, `127.0.0.1` or `[::1]`. Chorus SHALL answer 201 with a new `client_id` and the stored metadata, `token_endpoint_auth_method` `none`. Bad metadata SHALL get 400 with `invalid_redirect_uri` or `invalid_client_metadata`.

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

`GET /index.php/apps/chorus/oauth/authorize` SHALL need the Nextcloud user's own sign-in. An unknown `client_id`, or a `redirect_uri` not registered exactly, SHALL get an error page and no redirect. Then a `response_type` other than `code`, a missing `code_challenge`, a method other than `S256`, a `resource` other than the endpoint URL, or a user without Chorus SHALL redirect with the matching error. Otherwise Chorus SHALL show the consent page.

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

The consent form SHALL post with Nextcloud's CSRF token. It SHALL ask for the most the client may do, `read`, `write` or `delete`, with `read` preselected; an approval with any other level, or none, SHALL get an error page with status 400 and issue no code. Approving SHALL redirect to the redirect URI with a `code`, the `state` and `iss` (the issuer). Denying SHALL redirect with `error` `access_denied`. A code SHALL be single-use and expire after 10 minutes.

#### Scenario: Approve

- **WHEN** `alice` approves client `Desk`
- **THEN** she is redirected to `http://127.0.0.1:33418/callback` with a `code`, the request's `state` and `iss`

#### Scenario: Deny

- **WHEN** `alice` denies client `Desk`
- **THEN** she is redirected with `error` `access_denied` and the request's `state`

#### Scenario: Forged approval

- **WHEN** a request posts an approval without a valid CSRF token
- **THEN** no code is issued

#### Scenario: Read is preselected

- **WHEN** `alice` opens a valid authorization request
- **THEN** the page offers `read`, `write` and `delete`, and `read` is selected

#### Scenario: Approval without a valid level

- **WHEN** `alice`'s browser posts an approval with level `none`, `admin` or no level
- **THEN** the response status is 400, nothing redirects and no code is issued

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

`GET /ocs/v2.php/apps/chorus/api/v1/oauth/clients` SHALL return, for the signed-in user only, one `{"grantId", "clientName", "expires", "maxLevel"}` per grant that still holds an unexpired refresh token, newest `expires` first. `expires` SHALL be the unix time in seconds when the grant's newest refresh token expires, `maxLevel` the client's cap or `null`. Every user with Chorus SHALL reach it, not only admins, with the CSRF rules of the admin API, whether OAuth is on or off.

#### Scenario: Own clients listed

- **GIVEN** `alice` approved client `Desk` and `bob` approved client `Laptop`
- **WHEN** `alice` sends `GET /api/v1/oauth/clients`
- **THEN** the response holds one entry, with `clientName` `Desk`, a `grantId` and `expires` 30 days after the last token request

#### Scenario: No clients

- **WHEN** a user who approved no client sends `GET /api/v1/oauth/clients`
- **THEN** the response is an empty list

#### Scenario: Level listed

- **GIVEN** `alice` approved client `Desk` at `read`, and client `Old` before levels existed
- **WHEN** `alice` sends `GET /api/v1/oauth/clients`
- **THEN** `Desk` has `maxLevel` `read` and `Old` has `maxLevel` `null`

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

### Requirement: Registration switch

Dynamic registration SHALL be on unless the boolean app config `oauth_registration_enabled` of `chorus` is false. An admin SHALL switch it on the admin page, with occ, or with `registration` in `POST /ocs/v2.php/apps/chorus/api/v1/oauth`, under the OAuth switch's password confirmation; `GET` SHALL return it beside `enabled`. While it is off, `/oauth/register` SHALL answer 404, the metadata SHALL leave out `registration_endpoint`, and registered clients SHALL keep working.

#### Scenario: Admin turns registration off

- **GIVEN** admin `root` confirmed the password
- **WHEN** `root` sends `POST /api/v1/oauth` with `enabled=true` and `registration=false`
- **THEN** the response holds `enabled` `true` and `registration` `false`
- **AND** a non-admin who sends the same request gets 403

#### Scenario: Registration off

- **GIVEN** OAuth is on, client `Desk` was registered, and then registration was turned off
- **WHEN** a client POSTs a registration
- **THEN** the response status is 404
- **AND** the metadata has no `registration_endpoint`
- **AND** `Desk` can still sign in and refresh its tokens

### Requirement: Document URL

A `client_id` that starts with `https://` SHALL be the URL of the client's metadata document. It SHALL have at most 2000 plain RFC 3986 characters, no userinfo, query or fragment, a path other than `/` without `.` or `..` segments, and a host that is neither local nor the instance's own. Any other such `client_id` SHALL get an error page.

#### Scenario: Refused document URL

- **WHEN** `alice` opens an authorization request with `client_id` `https://app.example/`
- **THEN** the response status is 400 and nothing redirects

### Requirement: Document fetch

At each authorization request with a document URL, Chorus SHALL fetch the document without following redirects, with a 5 second timeout, refusing local addresses, a status other than 200 and a body over 5120 bytes; a failure SHALL get an error page and no redirect. A user SHALL cause at most 60 fetches an hour. The consent post and the token and refresh requests SHALL use the client as last fetched and SHALL NOT fetch.

#### Scenario: Document cannot be fetched

- **GIVEN** `https://app.example/client.json` answers 404
- **WHEN** `alice` opens an authorization request with that `client_id`
- **THEN** the response status is 400, the page says the client's metadata could not be fetched, and nothing redirects

### Requirement: Document contents

The document SHALL be a JSON object whose `client_id` equals the URL exactly, with `redirect_uris` as for registration and no `client_secret` or `client_secret_expires_at`. Present auth methods SHALL allow `none`, `grant_types` SHALL hold `authorization_code` and only supported types, and `response_types` SHALL hold `code`. `client_name`, or else the URL's host, SHALL name the client. Any other document SHALL get an error page and no redirect.

#### Scenario: Invalid document

- **GIVEN** the document at `https://app.example/client.json` has `client_id` `https://other.example/client.json`
- **WHEN** `alice` opens an authorization request with `https://app.example/client.json`
- **THEN** the response status is 400 and nothing redirects

#### Scenario: Shared-secret client

- **GIVEN** the document at `https://app.example/client.json` has `token_endpoint_auth_method` `client_secret_basic`
- **WHEN** `alice` opens an authorization request with that `client_id`
- **THEN** the response status is 400 and nothing redirects

### Requirement: Document clients at the token endpoint

The token and refresh requests SHALL accept a document URL as `client_id` for a client Chorus fetched, and SHALL answer `invalid_client` for one it never fetched.

#### Scenario: Sign in with a metadata document

- **GIVEN** OAuth is on and a valid document at `https://app.example/client.json`
- **WHEN** `alice` approves an authorization request with that URL as `client_id`, and the client exchanges the code with the same `client_id`
- **THEN** the client gets an access token and a refresh token
- **AND** a refresh with that `client_id` works without fetching the document

#### Scenario: Unknown document client at the token endpoint

- **WHEN** a client posts a code with `client_id` `https://never.example/client.json`
- **THEN** the response status is 400 with `error` `invalid_client`

### Requirement: Consent page names the client

The consent page SHALL name the client and the redirect host, and for a document client also the `client_id` host. When every redirect URI of the client is on `localhost`, `127.0.0.1` or `[::1]`, it SHALL say that the client returns to the user's own computer.

#### Scenario: Consent page for a document client

- **GIVEN** a document at `https://app.example/client.json` with `client_name` `Desk` and only the redirect URI `http://127.0.0.1:33418/callback`
- **WHEN** `alice` opens a valid authorization request with that URL as `client_id`
- **THEN** the page names `Desk`, the `client_id` host `app.example` and the redirect host `127.0.0.1`
- **AND** it says that the client returns to the user's own computer

### Requirement: Cap on a client

The level chosen at consent SHALL cap the client: Chorus SHALL store it with the code, pass it to the tokens and keep it through every refresh. `grants`, "Client caps narrow grants", says what a cap does. A code or token without a stored level SHALL have no cap. A stored level Chorus does not know SHALL allow no tool. A browser session next to the token SHALL NOT lift the cap, nor stand in for a token that has ended or belongs to another user: such a request SHALL get 401.

#### Scenario: Cap survives a refresh

- **GIVEN** `alice` has grant `delete` on `files` and approved client `Desk` at `read`
- **WHEN** `Desk` refreshes its tokens and lists tools with the new access token
- **THEN** `files_write` is not listed

#### Scenario: Approved before levels existed

- **GIVEN** client `Old` holds tokens of `alice` from before Chorus stored levels, and `alice` has grant `delete` on `files`
- **WHEN** `Old` lists tools, refreshes its tokens and lists tools again
- **THEN** `files_write` is listed both times

#### Scenario: Unreadable level

- **GIVEN** a token whose stored level is `admin`
- **WHEN** its client lists tools
- **THEN** the result holds no tool

#### Scenario: Token sent with a browser session

- **GIVEN** client `Desk` is capped at `read` and `alice` has grant `delete` on `files`
- **WHEN** `Desk` lists tools with its token and the cookies of `alice`'s Nextcloud session
- **THEN** `files_write` is not listed

#### Scenario: Ended token sent with a browser session

- **GIVEN** client `Desk` holds an expired or revoked token of `alice`
- **WHEN** `Desk` lists tools with that token and the cookies of `alice`'s Nextcloud session
- **THEN** the response status is 401

### Requirement: Change own client's level

`PUT /ocs/v2.php/apps/chorus/api/v1/oauth/clients/{grantId}` with `level` SHALL cap every token of that grant when it belongs to the signed-in user, from the client's next request on, and return `{"maxLevel"}`. It SHALL need Nextcloud's password confirmation (non-strict). A level other than `read`, `write` or `delete` SHALL get 400, an unknown or another user's grant 404 `No such MCP client`; both SHALL change nothing. A Chorus access token SHALL NOT sign in here.

#### Scenario: Lower the level

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `delete`
- **WHEN** `alice` confirms her password and sends `PUT /api/v1/oauth/clients/<grantId of Desk>` with `level=read`
- **THEN** the response holds `maxLevel` `read`
- **AND** `Desk`'s access token no longer lists `files_write`, nor do its tokens after a refresh

#### Scenario: Raise the level

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `read`
- **WHEN** `alice` confirms her password and sends the PUT with `level=delete`
- **THEN** `Desk`'s access token lists `files_write`

#### Scenario: Level changed during a refresh

- **GIVEN** client `Desk` is capped at `delete` and is refreshing its tokens
- **WHEN** `alice` sets its level to `read` before the refresh finishes
- **THEN** every token of the grant, the new ones included, is capped at `read`

#### Scenario: A client tries to lift its own cap

- **GIVEN** client `Desk` holds an access token capped at `read`
- **WHEN** it sends the PUT for its own grant with that token as Bearer
- **THEN** the response status is 401 and the cap is unchanged

#### Scenario: Another user's client

- **WHEN** `bob` sends the PUT for a grant of `alice`
- **THEN** the response is 404 with message `No such MCP client` and the cap is unchanged

#### Scenario: Not a level

- **WHEN** `alice` sends the PUT for her own grant with `level=none`
- **THEN** the response is 400 with message `The level must be read, write or delete` and the cap is unchanged

#### Scenario: Password not confirmed

- **GIVEN** `alice` has not confirmed her password in the last 30 minutes
- **WHEN** the page sends the PUT without a password confirmation
- **THEN** Nextcloud refuses it with 403 and the cap is unchanged

### Requirement: Level choice in personal settings

The personal settings section SHALL show each client's level and let the user pick `read`, `write` or `delete`. A client without a cap SHALL show that none is set. Saving another level SHALL ask for the password through Nextcloud's password confirmation dialog, then send the PUT of "Change own client's level".

#### Scenario: Change the level on the page

- **GIVEN** `alice` approved client `Desk` at `delete`
- **WHEN** she picks `read` for `Desk`, presses Save and confirms her password
- **THEN** the page shows `Desk` at `read` and `Desk` can no longer call `files_write`

#### Scenario: Client without a cap

- **GIVEN** `alice` approved client `Old` before levels existed
- **WHEN** she opens Settings → Personal → Chorus
- **THEN** `Old` shows `No limit set`

### Requirement: Only the user approves a client

`GET` and `POST /index.php/apps/chorus/oauth/authorize` SHALL go on only for the user's own sign-in: a session Nextcloud opened after its login page or single sign-on, or the login password. A request with a Bearer token SHALL never count as one. Any other signed-in request SHALL first of all get an error page with status 400 that asks for a sign-in in a browser. Chorus SHALL then fetch nothing, issue no code and leave no approval waiting.

#### Scenario: App password at the authorization request

- **GIVEN** a program holds an app password of `alice`
- **WHEN** it opens a valid authorization request with that app password as HTTP Basic, as Bearer, or with the cookie of such a sign-in
- **THEN** the response status is 400, the page says that the sign-in uses an app password, and it holds no nonce

#### Scenario: A program approves for itself

- **GIVEN** a program holds an app password of `alice`
- **WHEN** it posts an approval at level `delete` with that app password and a valid CSRF token
- **THEN** the response status is 400, nothing redirects and no code is issued

#### Scenario: One-time login token at the authorization request

- **GIVEN** a program holds a one-time token from Nextcloud's QR code login of `alice`
- **WHEN** it opens a valid authorization request with that token as Bearer
- **THEN** the response status is 400 and the page holds no nonce

#### Scenario: Token of a sign-in app

- **GIVEN** a sign-in app of Nextcloud accepts its own Bearer tokens and opens a session for them, as for a browser
- **WHEN** a program opens or approves an authorization request with such a token as Bearer
- **THEN** the response status is 400 and no code is issued

#### Scenario: Chorus token at the authorization request

- **WHEN** a client opens a valid authorization request with a Chorus access token as Bearer
- **THEN** it is redirected to the Nextcloud login page, as a request without a sign-in is

### Requirement: Only the user changes OAuth clients and settings

`POST /ocs/v2.php/apps/chorus/api/v1/oauth` and `PUT` and `DELETE /ocs/v2.php/apps/chorus/api/v1/oauth/clients/{grantId}` SHALL refuse every sign-in that "Only the user approves a client" refuses, with HTTP 403 and message `Password confirmation is required`, changing nothing. This SHALL hold also where Nextcloud itself asks for no password confirmation, because of the user's sign-in backend or address. `GET /api/v1/oauth` SHALL answer an admin's app password.

#### Scenario: A program raises a client's level

- **GIVEN** Nextcloud skips the password confirmation for the program's address, and `alice`'s client `Desk` is capped at `read`
- **WHEN** the program sends `PUT /api/v1/oauth/clients/<grantId of Desk>` with `level=delete` and an app password of `alice`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and the cap is still `read`

#### Scenario: A program revokes a client

- **GIVEN** Nextcloud skips the password confirmation for the program's address
- **WHEN** the program sends `DELETE /api/v1/oauth/clients/<grantId of Desk>` with an app password of `alice`
- **THEN** the response is HTTP 403 and `Desk`'s tokens still work

#### Scenario: A program switches OAuth

- **GIVEN** Nextcloud skips the password confirmation for the program's address, and OAuth is on
- **WHEN** the program sends `POST /api/v1/oauth` with `enabled=false` and an app password of admin `root`
- **THEN** the response is HTTP 403 and OAuth stays on

#### Scenario: Token of a sign-in app at a write API

- **GIVEN** a sign-in app of Nextcloud accepts its own Bearer tokens and opens a session for them, as for a browser
- **WHEN** a program sends one of these writes with such a token as Bearer
- **THEN** the response is HTTP 403 and nothing changes

#### Scenario: Reading with an app password

- **WHEN** a program sends `GET /api/v1/oauth` with an app password of admin `root`
- **THEN** the response says whether OAuth is on

### Requirement: Only the user reads the list of clients

`GET /ocs/v2.php/apps/chorus/api/v1/oauth/clients` SHALL refuse every sign-in that "Only the user approves a client" refuses, with HTTP 403.

#### Scenario: A program reads the list

- **WHEN** a program sends `GET /api/v1/oauth/clients` with an app password of `alice`
- **THEN** the response is HTTP 403 and names no client

#### Scenario: The user reads the list

- **WHEN** `alice` opens her personal settings in a browser
- **THEN** the page lists her clients
