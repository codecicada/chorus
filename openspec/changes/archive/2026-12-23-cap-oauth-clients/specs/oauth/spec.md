## ADDED Requirements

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

## MODIFIED Requirements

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
