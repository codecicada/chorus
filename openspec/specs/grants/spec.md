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

For a user and an app, the effective grant SHALL be the user's own grant if set; otherwise the highest grant among the user's groups; otherwise the app's default grant if set; otherwise `read`. Levels SHALL be ordered `none` < `read` < `write` < `delete`.

#### Scenario: No grant set

- **GIVEN** no grant for app `files`
- **THEN** every user's effective grant on `files` is `read`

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
