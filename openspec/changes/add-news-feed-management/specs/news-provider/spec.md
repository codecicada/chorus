## RENAMED Requirements

- FROM: `### Requirement: Six tools with honest hints`
- TO: `### Requirement: Tools with honest hints`

## MODIFIED Requirements

### Requirement: Tools with honest hints

The provider SHALL publish `list_feeds`, `list_items` and `read_item` readOnly; `mark_read`, `mark_unread`, `set_starred`, `rename_feed`, `move_feed` and `rename_folder` idempotent; `add_feed` and `create_folder` as plain writes; and `delete_feed` and `delete_folder` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the News app enabled lists tools
- **THEN** the News tools are `news_list_feeds`, `news_list_items`, `news_read_item`, `news_mark_read`, `news_mark_unread`, `news_set_starred`, `news_add_feed`, `news_rename_feed`, `news_move_feed`, `news_delete_feed`, `news_create_folder`, `news_rename_folder` and `news_delete_folder`
- **AND** their `[readOnly, destructive]` hints are `list_feeds [true, false]`, `list_items [true, false]`, `read_item [true, false]`, `mark_read [false, false]`, `mark_unread [false, false]`, `set_starred [false, false]`, `add_feed [false, false]`, `rename_feed [false, false]`, `move_feed [false, false]`, `delete_feed [false, true]`, `create_folder [false, false]`, `rename_folder [false, false]`, `delete_folder [false, true]`

## ADDED Requirements

### Requirement: Add a feed

`news_add_feed` SHALL require `url`, an `http://` or `https://` address, and take an optional `folderId`. It SHALL subscribe the user through News, load the feed's items, and return the feed as `news_list_feeds` lists it. A feed the user already has SHALL give `Feed already exists: <url>`, an address without a feed `No feed found at <url>`, and another scheme `url must be an http or https URL`.

#### Scenario: Add a feed

- **GIVEN** an address serving the feed `Chorus smoke feed` with two items
- **WHEN** the user calls `news_add_feed` with that `url`
- **THEN** the result is the feed with `title` `Chorus smoke feed`, `folderId` `null` and `unread` `2`

#### Scenario: Add it again

- **GIVEN** the user has that feed
- **WHEN** the user calls `news_add_feed` with the same `url`
- **THEN** the client gets the tool error `Feed already exists: <url>`

#### Scenario: Not a feed

- **WHEN** the user calls `news_add_feed` with an address that serves no feed
- **THEN** the client gets the tool error `No feed found at <url>`

#### Scenario: Unknown folder

- **WHEN** the user calls `news_add_feed` or `news_move_feed` with `folderId` `999999`
- **THEN** the client gets the tool error `Not found: folder 999999`
- **AND** no feed is added or moved

### Requirement: Rename and move feeds

`news_rename_feed` SHALL require `feedId` and a non-empty `title`. `news_move_feed` SHALL require `feedId` and `folderId`, a folder id or `null` for no folder. Both SHALL return the feed as `news_list_feeds` lists it.

#### Scenario: Move a feed into a folder

- **GIVEN** the user's folder with id `f`
- **WHEN** the user calls `news_move_feed` with a feed's id and `folderId` `f`
- **THEN** the result is the feed with `folderId` `f`

#### Scenario: Move a feed out of its folder

- **WHEN** the user calls `news_move_feed` with a feed's id and `folderId` `null`
- **THEN** the result is the feed with `folderId` `null`

### Requirement: Folders

`news_create_folder` SHALL require a non-empty `name`. `news_rename_folder` SHALL require `folderId` and a non-empty `name`. Both SHALL return the folder as `{id, name}`.

#### Scenario: Create and rename a folder

- **WHEN** the user calls `news_create_folder` with `name` `Tech`, then `news_rename_folder` with its id and `name` `Technology`
- **THEN** `news_list_feeds` lists the folder `Technology`

### Requirement: Delete feeds and folders

`news_delete_feed` SHALL require `feedId` and delete the feed with its items. `news_delete_folder` SHALL require `folderId` and delete the folder with its feeds and their items. Both SHALL delete at once and return `{"deleted": <id>}`.

#### Scenario: Delete a folder

- **GIVEN** a folder holding one feed
- **WHEN** the user calls `news_delete_folder` with its id
- **THEN** `news_list_feeds` lists neither the folder nor the feed

#### Scenario: Delete a feed

- **WHEN** the user calls `news_delete_feed` with a feed's id
- **THEN** `news_list_feeds` no longer lists it, and `news_list_items` with `unreadOnly` `false` lists none of its items
