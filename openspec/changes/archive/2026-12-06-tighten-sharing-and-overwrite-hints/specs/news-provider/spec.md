## MODIFIED Requirements

### Requirement: Tools with honest hints

The provider SHALL publish `list_feeds`, `list_items` and `read_item` readOnly; `mark_read`, `mark_unread`, `set_starred`, `rename_feed`, `move_feed` and `rename_folder` idempotent; `mark_all_read` destructive and idempotent; `add_feed` and `create_folder` as plain writes; and `delete_feed` and `delete_folder` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the News app enabled lists tools
- **THEN** the News tools are `news_list_feeds`, `news_list_items`, `news_read_item`, `news_mark_read`, `news_mark_all_read`, `news_mark_unread`, `news_set_starred`, `news_add_feed`, `news_rename_feed`, `news_move_feed`, `news_delete_feed`, `news_create_folder`, `news_rename_folder` and `news_delete_folder`
- **AND** their `[readOnly, destructive]` hints are `list_feeds [true, false]`, `list_items [true, false]`, `read_item [true, false]`, `mark_read [false, false]`, `mark_all_read [false, true]`, `mark_unread [false, false]`, `set_starred [false, false]`, `add_feed [false, false]`, `rename_feed [false, false]`, `move_feed [false, false]`, `delete_feed [false, true]`, `create_folder [false, false]`, `rename_folder [false, false]`, `delete_folder [false, true]`

### Requirement: Mark items read

`news_mark_read` SHALL require `itemIds`; `feedId`, `folderId` or `all` SHALL give `Use news_mark_all_read to mark a feed, a folder or everything read`. `news_mark_all_read` SHALL take exactly one of `feedId`, `folderId` and `all` (`true`), else give `Give exactly one of feedId, folderId or all`, and mark read only items up to `newestItemId`, by default the user's newest item at the time of the call. `news_mark_unread` SHALL require `itemIds`. Each SHALL return `{"marked": <count>}`.

#### Scenario: Mark items read

- **GIVEN** unread items with ids `1` and `2`
- **WHEN** the user calls `news_mark_read` with `itemIds` `[1]`
- **THEN** the result is `{"marked": 1}` and item `2` stays unread

#### Scenario: Bulk marking needs the other tool

- **WHEN** the user calls `news_mark_read` with `all` `true`
- **THEN** the client gets the tool error `Use news_mark_all_read to mark a feed, a folder or everything read`
- **AND** no item changes

#### Scenario: Mark everything read

- **GIVEN** a user with unread items
- **WHEN** the user calls `news_mark_all_read` with `all` `true`
- **THEN** `news_list_items` lists no item

#### Scenario: Ceiling

- **GIVEN** unread items with ids `1` and `2`
- **WHEN** the user calls `news_mark_all_read` with `all` `true` and `newestItemId` `1`
- **THEN** item `2` stays unread

#### Scenario: A write grant marks items but not everything

- **GIVEN** a user whose grant on `news` is `write`
- **WHEN** the user lists tools
- **THEN** `news_mark_read` is listed and `news_mark_all_read` is not

### Requirement: Add a feed

`news_add_feed` SHALL require `url`, an `http://` or `https://` address, and take an optional `folderId`. Like News's own API, it SHALL first purge the feeds the user deleted more than 10 minutes ago, then subscribe the user through News, load the feed's items, and return the feed as `news_list_feeds` lists it. A feed the user already has SHALL give `Feed already exists: <url>`, an address without a feed `No feed found at <url>`, and another scheme `url must be an http or https URL`.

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
