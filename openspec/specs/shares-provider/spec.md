# shares-provider Specification

## Purpose

The shares provider lets MCP clients see and manage the signed-in user's file shares. Chorus
bundles it under the app id `files_sharing`, so its tools are published as
`files_sharing_<name>`.

## Requirements

### Requirement: Four tools with honest hints

The provider SHALL publish `list_shares` readOnly, `share` destructive, `update_share` destructive and idempotent, and `unshare` destructive. A share hands data to another person, so `share` and `update_share` need the `delete` grant.

#### Scenario: Tool list and hints

- **WHEN** a user with file sharing enabled lists tools
- **THEN** the shares tools are `files_sharing_list_shares`, `files_sharing_share`, `files_sharing_update_share` and `files_sharing_unshare`
- **AND** their `[readOnly, destructive]` hints are `list_shares [true, false]`, `share [false, true]`, `update_share [false, true]`, `unshare [false, true]`

#### Scenario: A write grant cannot share

- **GIVEN** a user whose grant on `files_sharing` is `write`
- **WHEN** the user lists tools
- **THEN** `files_sharing_list_shares` is listed and `files_sharing_share`, `files_sharing_update_share` and `files_sharing_unshare` are not

### Requirement: Share fields

A share SHALL be returned as `{id, type, path, itemType, sharedWith, sharedWithName, permissions, expiration, note, owner, sharedBy, url}`. `id` SHALL be the full share id (for example `ocinternal:42`), `type` one of `user`, `group`, `link`, `email`, `remote`, `team`, `room` and `deck`, and `itemType` `file` or `folder`. Paths SHALL be relative to the user's files.

#### Scenario: A user share

- **GIVEN** the folder `Plans` shared with `bob` to read and update
- **WHEN** its owner lists shares
- **THEN** the share has `type` `user`, `path` `Plans`, `itemType` `folder`, `sharedWith` `bob` and `permissions` `["read", "update"]`

### Requirement: Permissions, dates and links

`permissions` SHALL be a list of `read`, `update`, `create`, `delete` and `share`, and `expiration` a date (`YYYY-MM-DD`) in the user's time zone, or `null`; a given expiration SHALL mean midnight of that day in the user's time zone. `url` SHALL be the public address of a link share and `null` otherwise. Passwords SHALL NOT be returned.

#### Scenario: A link share

- **GIVEN** a public link on `Report.pdf` made in the web interface
- **WHEN** its owner lists shares
- **THEN** the share has `type` `link`, a `url`, and no password

#### Scenario: Expiration in the user's time zone

- **GIVEN** a user whose time zone is `America/New_York`
- **WHEN** the user calls `files_sharing_update_share` with expiration `2030-01-10`
- **THEN** the result has `expiration` `2030-01-10`

### Requirement: List shares

`files_sharing_list_shares` SHALL take `direction`, `by_me` (default) or `with_me`, and `path`. `by_me` SHALL list the shares the user made, of every type; `with_me` the user and group shares made with the user. With `path` it SHALL keep the shares of that file or folder.

#### Scenario: Shares with me

- **GIVEN** `alice` shared `Plans` with `bob`
- **WHEN** `bob` calls `files_sharing_list_shares` with direction `with_me`
- **THEN** the list holds that share with `owner` `alice`

### Requirement: Share a file or folder

`files_sharing_share` SHALL require `path`, `shareType` (`user` or `group`) and `shareWith`, take `permissions` (default: the server's default share permissions, always with `read`), `expiration` and `note`, create the share through Nextcloud's share manager, and return it. On a file, `create` and `delete` SHALL be dropped. Nextcloud's refusals (sharing policy, unknown recipient, already shared, more permissions than the user has) SHALL reach the client as tool errors with Nextcloud's message.

#### Scenario: Share with a user

- **WHEN** a user calls `files_sharing_share` with path `Plans`, shareType `user`, shareWith `bob` and permissions `["read"]`
- **THEN** the result is a `user` share of `Plans` with `bob` and `permissions` `["read"]`

#### Scenario: Unknown recipient

- **WHEN** a user calls `files_sharing_share` with shareWith `nosuchuser`
- **THEN** the client gets the tool error `Share recipient is not a valid user`

### Requirement: Change or remove a share

`files_sharing_update_share` SHALL require `id` and change only the given `permissions`, `expiration` (an empty string removes it) and `note`. `files_sharing_unshare` SHALL require `id`, delete the share, and return `{"unshared": <id>}`. Only the share's owner or the user who made it MAY change or remove it; anyone else, and an unknown id, SHALL get `Not found: share <id>`.

#### Scenario: Narrow a share

- **GIVEN** a share of `Plans` with `bob` to read and update
- **WHEN** its owner calls `files_sharing_update_share` with permissions `["read"]`
- **THEN** the result has `permissions` `["read"]`

#### Scenario: Someone else's share

- **GIVEN** a share made by `alice` with `bob`
- **WHEN** `bob` calls `files_sharing_unshare` with its id
- **THEN** the client gets the tool error `Not found: share <id>`

### Requirement: No public links

`files_sharing_share` SHALL NOT create link, email, federated, team, Talk or Deck shares: any `shareType` but `user` and `group` SHALL be refused by the input schema.

#### Scenario: Link refused

- **WHEN** a client calls `files_sharing_share` with shareType `link`
- **THEN** the client gets a tool error and no share is created
