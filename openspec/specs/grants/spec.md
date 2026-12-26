# grants Specification

## Purpose

Grants let an admin decide, per app, how far each user may act through Chorus: `none`, `read`,
`write` or `delete`. They are part of Chorus's security model. Nextcloud's own permission checks
still apply inside every tool; grants narrow which tools a user can reach at all, and Chorus
enforces them before any provider runs, so a provider cannot widen them.

## Requirements

### Requirement: Chorus enforces grants, not providers

Chorus SHALL decide from grants which tools a user may list and call, and SHALL NOT call a provider for a tool the user may not use. Providers SHALL NOT need to check grants.

#### Scenario: Provider is not called for a tool above the grant

- **GIVEN** user `alice` has grant `read` on app `demo`
- **WHEN** `alice` calls `demo_remove`, a destructive tool
- **THEN** the call is refused and the provider's `callTool` is not called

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

### Requirement: Grants filter tools

A tool SHALL be listed and callable only when its level is at most the caller's effective grant on its app. A call to a hidden tool SHALL be refused as an unknown tool. Grants SHALL be applied after the duplicate-name checks, so they never decide which tool keeps a public name.

#### Scenario: Read grant hides write and delete tools

- **GIVEN** `alice` has effective grant `read` on `files`
- **WHEN** `alice` lists tools
- **THEN** `files_list` and `files_read` are listed, and `files_write`, `files_create_folder` and `files_delete` are not

#### Scenario: Write grant

- **GIVEN** `alice` has effective grant `write` on `files`
- **WHEN** `alice` lists tools
- **THEN** `files_create_folder` is listed, and `files_write` and `files_delete` are not

#### Scenario: Calling a hidden tool

- **GIVEN** `alice` has effective grant `read` on `files`
- **WHEN** `alice` calls `files_delete`
- **THEN** the call is refused with `Unknown tool: files_delete`

#### Scenario: Grant none

- **GIVEN** `alice` has effective grant `none` on `files`
- **WHEN** `alice` lists tools
- **THEN** no `files_` tool is listed

#### Scenario: A hidden tool still collides

- **GIVEN** app `deck` tool `board_list` and app `deck_board` tool `list`, and `alice` has grant `none` on `deck`
- **WHEN** `alice` lists tools
- **THEN** `deck_board_list` is not listed

### Requirement: occ commands manage grants

Chorus SHALL provide `chorus:grant:set <app> <level>`, `chorus:grant:remove <app>` and `chorus:grant:list [<app>]`. `set` and `remove` SHALL take exactly one target: `--user=<uid>`, `--group=<gid>` or `--default`. A command SHALL fail with a non-zero exit code and change nothing when the app id breaks the app id rule, the level is not one of `none`, `read`, `write`, `delete`, the user or group does not exist, or the target count is not one. `list` SHALL support `--output=json`.

#### Scenario: Grant a group

- **WHEN** an admin runs `occ chorus:grant:set files delete --group=ops`
- **THEN** members of `ops` without a user grant on `files` can list `files_delete`

#### Scenario: Replace a grant

- **GIVEN** group `ops` has grant `delete` on `files`
- **WHEN** an admin runs `occ chorus:grant:set files read --group=ops`
- **THEN** `ops` has grant `read` on `files`

#### Scenario: Remove a grant

- **GIVEN** `alice` has grant `delete` on `files` and no group grant
- **WHEN** an admin runs `occ chorus:grant:remove files --user=alice`
- **THEN** `alice`'s effective grant on `files` is `read`

#### Scenario: Invalid level

- **WHEN** an admin runs `occ chorus:grant:set files admin --user=alice`
- **THEN** the command fails with `Unknown level: admin` and no grant changes

#### Scenario: Unknown user

- **WHEN** an admin runs `occ chorus:grant:set files read --user=nobody`
- **THEN** the command fails with `Unknown user: nobody` and no grant changes

#### Scenario: Unknown group

- **WHEN** an admin runs `occ chorus:grant:set files read --group=nobody`
- **THEN** the command fails with `Unknown group: nobody` and no grant changes

#### Scenario: Invalid app id

- **WHEN** an admin runs `occ chorus:grant:set My-App read --default`
- **THEN** the command fails with `Invalid app id: My-App` and no grant changes

#### Scenario: Not exactly one target

- **WHEN** an admin runs `occ chorus:grant:set files read --user=alice --default`
- **THEN** the command fails with `Give exactly one of --user, --group or --default` and no grant changes

#### Scenario: List as JSON

- **GIVEN** the default grant of `files` is `write` and `ops` has `delete` on `files`
- **WHEN** an admin runs `occ chorus:grant:list files --output=json`
- **THEN** the output is a JSON list holding `{"app": "files", "target": "default", "id": null, "level": "write"}` and `{"app": "files", "target": "group", "id": "ops", "level": "delete"}`

### Requirement: Grants of deleted users and groups are removed

When a user or a group is deleted, Chorus SHALL delete that target's grants.

#### Scenario: User deleted

- **GIVEN** `alice` has grant `delete` on `files`
- **WHEN** `alice` is deleted and a new user `alice` is created
- **THEN** the new `alice` has no user grant on `files`

#### Scenario: Group deleted

- **GIVEN** group `ops` has grant `delete` on `files`
- **WHEN** `ops` is deleted
- **THEN** `occ chorus:grant:list files` shows no grant for `ops`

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

### Requirement: Admin API writes need password confirmation

`POST` and `DELETE /api/v1/grants` and `POST /api/v1/fallback` SHALL need a password confirmation in the last 30 minutes (Nextcloud's non-strict password confirmation), and SHALL otherwise be refused with HTTP 403 and message `Password confirmation is required`, changing nothing. A fresh sign-in counts; Basic auth with an app password never does. `GET` routes and occ commands SHALL need none.

#### Scenario: Grant write with an app password

- **GIVEN** an admin signed in with Basic auth and an app password
- **WHEN** the admin sends `POST /api/v1/grants` with `app=files`, `level=read`, `default=true`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and no grant changes
- **AND** `GET /api/v1/grants` with the same credentials succeeds

#### Scenario: Fallback write with an app password

- **GIVEN** an admin signed in with Basic auth and an app password
- **WHEN** the admin sends `POST /api/v1/fallback` with `level=none`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and the fallback is unchanged

#### Scenario: Write after a fresh sign-in

- **GIVEN** an admin who signed in through the login form less than 30 minutes ago
- **WHEN** the admin's browser session sends `DELETE /api/v1/grants` with `app=files`, `default=true` and a valid `requesttoken`
- **THEN** the request succeeds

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

### Requirement: Client caps narrow grants

When a request is signed in with an OAuth token that has a cap (`oauth`, "Cap on a client") or with an app password that has a limit (`app-clients`, "Limit on an app password"), Chorus SHALL use the lower of the effective grant and the cap wherever a grant decides which tools are listed and callable. A cap SHALL NOT raise a grant. Requests signed in with a login password, or with a token or app password without a cap, SHALL use the effective grant alone.

#### Scenario: Capped below the grant

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `read`
- **WHEN** `Desk` lists tools and calls `files_write`
- **THEN** `files_read` is listed and `files_write` is not
- **AND** the call is refused with `Unknown tool: files_write`

#### Scenario: Capped above the grant

- **GIVEN** `alice` has grant `read` on `files` and client `Desk` is capped at `delete`
- **WHEN** `Desk` lists tools
- **THEN** `files_write` is not listed

#### Scenario: App password

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `read`
- **WHEN** another client of `alice` lists tools with an app password that has no limit
- **THEN** `files_write` is listed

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
