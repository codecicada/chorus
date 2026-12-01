## ADDED Requirements

### Requirement: Admin API manages grants

Chorus SHALL provide an OCS API under `/ocs/v2.php/apps/chorus/api/v1/grants`: `GET` lists grants (optionally of one `app`), `POST` sets one (`app`, `level`, and exactly one of `user`, `group`, `default`), `DELETE` removes one (`app` and one target). Rows SHALL have the shape of `occ chorus:grant:list --output=json`. Only admins SHALL reach it. A request signed in with a browser session SHALL be refused unless it carries a valid `requesttoken` or the `OCS-APIRequest: true` header.

#### Scenario: List grants of one app

- **GIVEN** the default grant of `files` is `write`
- **WHEN** an admin sends `GET /api/v1/grants?app=files`
- **THEN** `ocs.data` holds `{"app": "files", "target": "default", "id": null, "level": "write"}`

#### Scenario: Set a grant

- **WHEN** an admin sends `POST /api/v1/grants` with `app=files`, `level=delete`, `group=ops`
- **THEN** `ops` has grant `delete` on `files` and `ocs.data` is that row

#### Scenario: Remove a grant

- **GIVEN** `alice` has grant `delete` on `files`
- **WHEN** an admin sends `DELETE /api/v1/grants` with `app=files`, `user=alice`
- **THEN** `alice` has no user grant on `files` and `ocs.data.removed` is `true`

#### Scenario: Remove a missing grant

- **GIVEN** `alice` has no user grant on `files`
- **WHEN** an admin sends `DELETE /api/v1/grants` with `app=files`, `user=alice`
- **THEN** the request succeeds and `ocs.data.removed` is `false`

#### Scenario: Not an admin

- **WHEN** a user who is not an admin sends any request to the API
- **THEN** the request is refused with HTTP 403 and no grant changes

#### Scenario: Browser session without CSRF protection

- **GIVEN** an admin's browser session cookie
- **WHEN** a `POST /api/v1/grants` carries the cookie but neither a valid `requesttoken` nor `OCS-APIRequest: true`
- **THEN** the request is refused and no grant changes

### Requirement: API refuses what occ refuses

The API SHALL refuse with HTTP 400, change nothing, and give in `ocs.meta.message` the same message as `occ chorus:grant:set` or `chorus:grant:remove` for the same input: invalid app id, unknown level, unknown user, unknown group, or not exactly one target.

#### Scenario: Unknown user

- **WHEN** an admin sends `POST /api/v1/grants` with `app=files`, `level=read`, `user=nobody`
- **THEN** the response is HTTP 400 with message `Unknown user: nobody` and no grant changes

#### Scenario: Not exactly one target

- **WHEN** an admin sends `POST /api/v1/grants` with `app=files`, `level=read`, `user=alice`, `default=true`
- **THEN** the response is HTTP 400 with message `Give exactly one of --user, --group or --default`

### Requirement: Settings page

Chorus SHALL add a "Chorus" section under Settings → Administration. Its page SHALL list the grants grouped by app and let the admin set and remove user, group and default grants through the admin API, showing the API's refusal message when a change is refused.

#### Scenario: Admin sets a grant on the page

- **WHEN** an admin opens Settings → Administration → Chorus and sets `files` to `write` for group `staff`
- **THEN** the page lists `staff` with `write` under `files`

#### Scenario: Refusal shown

- **WHEN** an admin sets a grant for user `nobody` on the page
- **THEN** the page shows `Unknown user: nobody` and the list is unchanged
