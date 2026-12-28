## MODIFIED Requirements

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
