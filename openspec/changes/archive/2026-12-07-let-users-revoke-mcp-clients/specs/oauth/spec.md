## ADDED Requirements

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
