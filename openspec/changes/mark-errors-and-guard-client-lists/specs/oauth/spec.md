## MODIFIED Requirements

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

## ADDED Requirements

### Requirement: Only the user reads the list of clients

`GET /ocs/v2.php/apps/chorus/api/v1/oauth/clients` SHALL refuse every sign-in that "Only the user approves a client" refuses, with HTTP 403.

#### Scenario: A program reads the list

- **WHEN** a program sends `GET /api/v1/oauth/clients` with an app password of `alice`
- **THEN** the response is HTTP 403 and names no client

#### Scenario: The user reads the list

- **WHEN** `alice` opens her personal settings in a browser
- **THEN** the page lists her clients
