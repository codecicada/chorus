## MODIFIED Requirements

### Requirement: Effective grant

For a user and an app, the effective grant SHALL be the user's own grant if set; otherwise the highest grant among the user's groups; otherwise the app's default grant if set; otherwise the fallback grant. Levels SHALL be ordered `none` < `read` < `write` < `delete`.

#### Scenario: No grant set

- **GIVEN** no grant for app `files` and the fallback grant was never set
- **THEN** every user's effective grant on `files` is `read`

#### Scenario: Fallback none

- **GIVEN** the fallback grant is `none` and no grant for app `files`
- **THEN** every user's effective grant on `files` is `none`, and `files` tools are not listed

#### Scenario: App default

- **GIVEN** the default grant of `files` is `write`, and `alice` has no user or group grant
- **THEN** `alice`'s effective grant on `files` is `write`

#### Scenario: Highest group grant wins

- **GIVEN** `alice` is in groups `staff` (grant `write`) and `ops` (grant `delete`) for `files`
- **THEN** `alice`'s effective grant on `files` is `delete`

#### Scenario: Group grant beats the default

- **GIVEN** the default grant of `files` is `delete` and `alice`'s group `staff` has `read`
- **THEN** `alice`'s effective grant on `files` is `read`

#### Scenario: User grant overrides groups

- **GIVEN** `alice`'s group `ops` has grant `delete` on `files` and `alice` has grant `none`
- **THEN** `alice`'s effective grant on `files` is `none`

### Requirement: Settings page

Chorus SHALL add a "Chorus" section under Settings → Administration. Its page SHALL list the grants grouped by app and let the admin set and remove user, group and default grants, and choose the fallback grant, through the admin API, showing the API's refusal message when a change is refused.

#### Scenario: Admin sets a grant on the page

- **WHEN** an admin opens Settings → Administration → Chorus and sets `files` to `write` for group `staff`
- **THEN** the page lists `staff` with `write` under `files`

#### Scenario: Refusal shown

- **WHEN** an admin sets a grant for user `nobody` on the page
- **THEN** the page shows `Unknown user: nobody` and the list is unchanged

#### Scenario: Fallback on the settings page

- **WHEN** an admin chooses `none` as the fallback grant on the page
- **THEN** the fallback grant is `none`

## ADDED Requirements

### Requirement: Fallback grant

The fallback grant SHALL be `read` until an admin sets it, and SHALL be `none` or `read` only. `occ chorus:grant:fallback [<level>]` SHALL print it, or set it when a level is given. `GET /ocs/v2.php/apps/chorus/api/v1/fallback` SHALL return `{"level": ...}` and `POST` with `level` SHALL set it, for admins only, with the CSRF rules of the grants API. Any other level SHALL be refused with `The fallback must be none or read`, changing nothing.

#### Scenario: Set the fallback with occ

- **WHEN** an admin runs `occ chorus:grant:fallback none`
- **THEN** `occ chorus:grant:fallback` prints `none`

#### Scenario: Set the fallback through the API

- **WHEN** an admin sends `POST /api/v1/fallback` with `level=none`
- **THEN** `ocs.data` is `{"level": "none"}`

#### Scenario: A destructive fallback is refused

- **WHEN** an admin runs `occ chorus:grant:fallback delete`
- **THEN** the command fails with `The fallback must be none or read` and the fallback is unchanged

#### Scenario: Not an admin

- **WHEN** a user who is not an admin sends `POST /api/v1/fallback`
- **THEN** the request is refused with HTTP 403 and the fallback is unchanged
