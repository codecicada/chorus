## ADDED Requirements

### Requirement: Admin API writes need password confirmation

`POST` and `DELETE /api/v1/grants` and `POST /api/v1/fallback` SHALL need a password confirmation in the last 30 minutes (Nextcloud's non-strict password confirmation), and SHALL otherwise be refused with HTTP 403 and message `Password confirmation is required`, changing nothing. A fresh login or Basic auth with the login password counts; Basic auth with an app password does not. `GET` routes and occ commands SHALL need none.

#### Scenario: Grant write with an app password

- **GIVEN** an admin signed in with Basic auth and an app password
- **WHEN** the admin sends `POST /api/v1/grants` with `app=files`, `level=read`, `default=true`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and no grant changes
- **AND** `GET /api/v1/grants` with the same credentials succeeds

#### Scenario: Fallback write with an app password

- **GIVEN** an admin signed in with Basic auth and an app password
- **WHEN** the admin sends `POST /api/v1/fallback` with `level=none`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and the fallback is unchanged

#### Scenario: Write with the login password

- **GIVEN** an admin signed in with Basic auth and the login password
- **WHEN** the admin sends `POST /api/v1/grants` with `app=files`, `level=delete`, `group=ops`
- **THEN** `ops` has grant `delete` on `files`

### Requirement: Settings page confirms the password

Before each change, the settings page SHALL ask for the admin's password with Nextcloud's password dialog when the last confirmation is older than 30 minutes. When the dialog is cancelled or not available, or the API refuses for a missing confirmation, the page SHALL say that the password must be confirmed and keep the previous value.

#### Scenario: Dialog cancelled

- **GIVEN** the admin's last password confirmation is older than 30 minutes
- **WHEN** the admin sets a grant on the page and cancels the password dialog
- **THEN** the page says that the password must be confirmed and no grant changes

#### Scenario: Dialog confirmed

- **GIVEN** the admin's last password confirmation is older than 30 minutes
- **WHEN** the admin chooses `none` as the fallback grant on the page and confirms the password
- **THEN** the fallback grant is `none`
