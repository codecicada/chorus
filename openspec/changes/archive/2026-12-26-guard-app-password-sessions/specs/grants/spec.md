# grants Delta

## ADDED Requirements

### Requirement: Only the user changes grants

`POST` and `DELETE /api/v1/grants` and `POST /api/v1/fallback` SHALL refuse every sign-in that is not the admin's own (`oauth`, "Only the user approves a client"), such as an app password, with the 403 of "Admin API writes need password confirmation", changing nothing. This SHALL hold also where Nextcloud itself asks for no password confirmation, because of the admin's sign-in backend or address.

#### Scenario: App password where Nextcloud skips the confirmation

- **GIVEN** Nextcloud skips the password confirmation for the program's address
- **WHEN** the program sends `POST /api/v1/grants`, `DELETE /api/v1/grants` or `POST /api/v1/fallback` with an admin's app password, as HTTP Basic or as Bearer
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and no grant and no fallback changes

#### Scenario: One-time login token where Nextcloud skips the confirmation

- **GIVEN** Nextcloud skips the password confirmation for the program's address
- **WHEN** the program sends `POST /api/v1/fallback` with a one-time token from the admin's QR code login as Bearer
- **THEN** the response is HTTP 403 and the fallback is unchanged

#### Scenario: Reading grants with an app password

- **WHEN** a program sends `GET /api/v1/grants` with an admin's app password
- **THEN** the response lists the grants
