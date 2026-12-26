# oauth Delta

## MODIFIED Requirements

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

## ADDED Requirements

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

`POST /ocs/v2.php/apps/chorus/api/v1/oauth` and `PUT` and `DELETE /ocs/v2.php/apps/chorus/api/v1/oauth/clients/{grantId}` SHALL refuse every sign-in that "Only the user approves a client" refuses, with HTTP 403 and message `Password confirmation is required`, changing nothing. This SHALL hold also where Nextcloud itself asks for no password confirmation, because of the user's sign-in backend or address. The `GET` routes SHALL answer an app password as before.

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

- **WHEN** a program sends `GET /api/v1/oauth/clients` with an app password of `alice`
- **THEN** the response lists `alice`'s clients
