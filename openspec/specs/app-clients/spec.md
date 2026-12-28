# app-clients Specification

## Purpose

Clients that sign in to Chorus with a Nextcloud app password: how Chorus knows them, and the limit a
user can set on each. `grants`, "Client caps narrow grants", says what a limit does; `oauth` has the
same for OAuth clients.

## Requirements

### Requirement: Limit on an app password

A user SHALL be able to limit an app password to `read`, `write` or `delete` in Chorus. The limit SHALL hold for the app password in HTTP Basic and as a Bearer token, and SHALL survive its rotation. An app password without a limit, and a login password, SHALL have no cap. A stored level Chorus does not know SHALL allow no tool, and a limit that cannot be read SHALL fail the request.

#### Scenario: Basic and Bearer

- **GIVEN** `alice` has grant `delete` on `files` and limited the app password `Desk` to `read`
- **WHEN** a client lists tools and calls `files_write` with it, once with HTTP Basic and once as a Bearer token
- **THEN** both times `files_write` is not listed and the call is refused with `Unknown tool: files_write`

#### Scenario: Rotated app password

- **GIVEN** `Desk` is limited to `read`
- **WHEN** its client rotates it through Nextcloud and lists tools with the new secret
- **THEN** `files_write` is not listed

#### Scenario: Limit cannot be read

- **GIVEN** the Chorus tables cannot be read
- **WHEN** a client lists tools with an app password
- **THEN** the request fails and lists no tool

#### Scenario: Search obeys the limit

- **GIVEN** `Desk` is limited to `delete` and `alice` has grant `none` on `files`
- **WHEN** its client calls `chorus_search`
- **THEN** `searched` does not hold `files`

#### Scenario: Login password

- **GIVEN** `alice` has grant `delete` on `files` and limited `Desk` to `read`
- **WHEN** a client signs in with her login password and lists tools
- **THEN** `files_write` is listed

### Requirement: Several credentials in one request

When a request carries several credentials (an app password, the session of one, a Chorus token), the lowest limit among them SHALL count, and a browser session sent along SHALL NOT lift it. A request with an app password that has expired, that ended while the request ran, or that belongs to another user than the one signed in SHALL get 401.

#### Scenario: App password sent with a browser session

- **GIVEN** `Desk` is limited to `read`
- **WHEN** a client lists tools with it and the cookies of `alice`'s Nextcloud session
- **THEN** `files_write` is not listed

#### Scenario: App password session with a Chorus token

- **GIVEN** `Desk` is limited to `read`, and an OAuth client of `alice` is capped at `delete`
- **WHEN** a client lists tools with that client's token and the cookies of a session `Desk` started
- **THEN** `files_write` is not listed

#### Scenario: Rotated during the request

- **GIVEN** Nextcloud signed a request in with `Desk`
- **WHEN** `Desk` is rotated or revoked before Chorus looks up its limit
- **THEN** the response status is 401

#### Scenario: Another user's app password

- **WHEN** a client sends an app password of `bob` with the cookies of `alice`'s Nextcloud session
- **THEN** the response status is 401

### Requirement: Record of app passwords

Chorus SHALL record an app password when it first signs in to the MCP endpoint, without a limit, and SHALL update its name and last use at most hourly. It SHALL NOT record browser sessions, login passwords or any secret.

#### Scenario: Two first requests at once

- **WHEN** a client sends its first two requests at the same time
- **THEN** both succeed and its app password is recorded once

#### Scenario: Renamed app password

- **GIVEN** `Desk` was last recorded two hours ago and is now named `Laptop` in Nextcloud
- **WHEN** its client sends a request
- **THEN** it is listed as `Laptop`, with its limit unchanged

### Requirement: List own app passwords

`GET /ocs/v2.php/apps/chorus/api/v1/app-clients` SHALL return, for the signed-in user only, one `{"tokenId", "name", "lastUsed", "maxLevel"}` per recorded app password that was not revoked, last used first. `lastUsed` SHALL be the unix time in seconds of its last use in Chorus, and `maxLevel` its limit or `null`. Every user with Chorus SHALL reach the route, with the CSRF rules of the admin API. A sign-in that is not the user's own (`oauth`, "Only the user approves a client") SHALL get 403.

#### Scenario: Listed after the first request

- **GIVEN** `alice` made the app password `Desk` and never used it with Chorus
- **WHEN** a client lists tools with it and `alice` then sends `GET /api/v1/app-clients`
- **THEN** the response holds one entry with `name` `Desk` and `maxLevel` `null`

#### Scenario: Another user

- **GIVEN** `Desk` is listed for `alice`
- **WHEN** `bob` sends `GET /api/v1/app-clients`
- **THEN** the response does not hold `Desk`

#### Scenario: A client reads the list

- **WHEN** a client sends `GET /api/v1/app-clients` with `alice`'s app password `Desk`
- **THEN** the response is HTTP 403 and names no app password

### Requirement: Change own app password's level

`PUT /ocs/v2.php/apps/chorus/api/v1/app-clients/{tokenId}` with `level` SHALL limit the user's own app password from its next request on and return `{"maxLevel"}`. It SHALL need Nextcloud's password confirmation (non-strict). A request signed in with an app password or carrying a Bearer `Authorization` header SHALL get 403 even with the password confirmed, another level 400, and an unknown, revoked or another user's app password 404 `No such app password`; all SHALL change nothing.

#### Scenario: Limit an app password

- **WHEN** `alice` confirms her password and sends `PUT /api/v1/app-clients/<tokenId of Desk>` with `level=read`
- **THEN** the response holds `maxLevel` `read` and the next request with `Desk` is limited to `read`

#### Scenario: A client tries to lift its own limit

- **GIVEN** `Desk` is limited to `read`
- **WHEN** its client sends the PUT with `level=delete`, signed in with `Desk`
- **THEN** the response status is 403 and the limit is unchanged

#### Scenario: App password session with a confirmed password

- **GIVEN** a session signed in with `Desk` in which `alice`'s password was confirmed a minute ago
- **WHEN** it sends the PUT with `level=delete`
- **THEN** the response status is 403 and the limit is unchanged

#### Scenario: Bearer token that is not an app password

- **WHEN** a request sends the PUT for `Desk` with a one-time login token of `alice` as `Authorization: Bearer`
- **THEN** the response status is 403 and the limit is unchanged

#### Scenario: Another user's app password level

- **WHEN** `bob` sends the PUT for `Desk`, an app password of `alice`
- **THEN** the response is 404 with message `No such app password` and the limit is unchanged

#### Scenario: Not a level

- **WHEN** `alice` sends the PUT for `Desk` with `level=none`
- **THEN** the response is 400 with message `The level must be read, write or delete` and the limit is unchanged

### Requirement: Lifetime of an app-password client

A revoked app password SHALL leave the list at once and be allowed no tool; a daily job SHALL delete its record after a day. A failure SHALL be logged and SHALL NOT stop the revocation. Deleting a user SHALL delete their records. The job SHALL also delete records without a limit that were unused for 30 days, and SHALL NOT delete one with a limit unless its app password was revoked.

#### Scenario: Revoked app password

- **GIVEN** `Desk` is limited to `read`
- **WHEN** `Desk` is revoked, and a web server that still has it cached serves a request with it
- **THEN** that request lists no tool, and `GET /api/v1/app-clients` does not hold `Desk`

#### Scenario: Unused client with a limit

- **GIVEN** `Desk`, limited to `read`, and `Old`, without a limit, were last used 31 days ago
- **WHEN** the daily job runs
- **THEN** `Old` is not listed any more, and `Desk` is listed and still limited to `read`

#### Scenario: Deleted user

- **WHEN** user `alice` is deleted
- **THEN** no record of her app passwords is left

### Requirement: App passwords in personal settings

The "Chorus" section under Settings → Personal SHALL list the user's app passwords after the OAuth clients, with name (as text, never as HTML), last use and level. Saving another level SHALL ask for the password through Nextcloud's dialog, then send the PUT. The section SHALL say that the limit covers Chorus only, not WebDAV or Nextcloud's other APIs, and link to the Security settings for revoking.

#### Scenario: Limit on the page

- **GIVEN** `Desk` signed in to Chorus and has no limit
- **WHEN** `alice` picks `read` for `Desk`, presses Save and confirms her password
- **THEN** the page shows `Desk` at `read` and `Desk` can no longer call `files_write`

#### Scenario: Name with markup

- **GIVEN** an app password named `<img src=x onerror=alert(1)>` that signed in to Chorus
- **WHEN** its user opens the section
- **THEN** the name shows as that literal text and no element is created from it

#### Scenario: No app passwords

- **WHEN** a user whose app passwords never signed in to Chorus opens the section
- **THEN** the page shows `No client signed in with an app password yet.`
