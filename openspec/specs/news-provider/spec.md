# news-provider Specification

## Purpose

The News provider lets MCP clients read the signed-in user's feeds from the News app and mark
items read or starred. Chorus bundles it under the app id `news`.

## Requirements

### Requirement: Tools with honest hints

The provider SHALL publish `list_feeds`, `list_items`, `read_item` and `get_feed_filter` readOnly; `mark_read`, `mark_unread`, `set_starred`, `rename_feed`, `move_feed` and `rename_folder` idempotent; `mark_all_read` and `set_feed_filter` destructive and idempotent; `add_feed` and `create_folder` as plain writes; and `delete_feed` and `delete_folder` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the News app enabled lists tools
- **THEN** the News tools are `news_list_feeds`, `news_list_items`, `news_read_item`, `news_mark_read`, `news_mark_all_read`, `news_mark_unread`, `news_set_starred`, `news_add_feed`, `news_rename_feed`, `news_move_feed`, `news_delete_feed`, `news_get_feed_filter`, `news_set_feed_filter`, `news_create_folder`, `news_rename_folder` and `news_delete_folder`
- **AND** their `[readOnly, destructive]` hints are `list_feeds [true, false]`, `list_items [true, false]`, `read_item [true, false]`, `mark_read [false, false]`, `mark_all_read [false, true]`, `mark_unread [false, false]`, `set_starred [false, false]`, `add_feed [false, false]`, `rename_feed [false, false]`, `move_feed [false, false]`, `delete_feed [false, true]`, `get_feed_filter [true, false]`, `set_feed_filter [false, true]`, `create_folder [false, false]`, `rename_folder [false, false]`, `delete_folder [false, true]`

### Requirement: Feeds and folders

`news_list_feeds` SHALL return `{folders, feeds, newestItemId}`: folders as `{id, name}`, feeds as `{id, title, url, link, folderId, unread, lastUpdateError}`, where `folderId` is `null` outside a folder, and `newestItemId` the user's newest item id or `null`.

#### Scenario: List feeds

- **GIVEN** a feed `Chorus smoke feed` with two unread items
- **WHEN** the user calls `news_list_feeds`
- **THEN** `feeds` holds that feed with `unread` `2`

### Requirement: Item fields

An item SHALL be returned as `{id, feedId, title, url, author, published, unread, starred, excerpt}`, where `published` is ISO 8601 in the user's time zone or `null`, and `excerpt` the start of the body as plain text, at most 300 characters. `news_read_item` SHALL require `id` and add `body`, the body as plain text, at most 200,000 characters, and `truncated`, `true` when the body was cut, else `false`. An unknown id SHALL give the tool error `Not found: item <id>`.

#### Scenario: Read an item

- **GIVEN** an item whose body is `<p>Hello <b>world</b></p>`
- **WHEN** the user calls `news_read_item` with its id
- **THEN** the result has `body` `Hello world` and `truncated` `false`

#### Scenario: A long body

- **GIVEN** an item whose body is 200,050 characters of plain text
- **WHEN** the user calls `news_read_item` with its id
- **THEN** the result has `body` its first 200,000 characters and `truncated` `true`

#### Scenario: Unknown item

- **WHEN** a user calls `news_read_item` with id `999999`
- **THEN** the client gets the tool error `Not found: item 999999`

### Requirement: List items

`news_list_items` SHALL return items newest first. It SHALL take `feedId` or `folderId` to keep to one feed or folder, `unreadOnly` (default `true`), `starred` to list starred items from every feed, read or not, `limit` (1 to 200, default 50) and `before` (an item id) to page back. `starred` with `feedId` or `folderId` SHALL give `starred cannot be combined with feedId or folderId`, and both `feedId` and `folderId` `Give feedId or folderId, not both`.

#### Scenario: Unread items of a feed

- **GIVEN** a feed with an unread item `Second item` and a read item `First item`
- **WHEN** the user calls `news_list_items` with that `feedId`
- **THEN** `structuredContent.items` holds `Second item` only

#### Scenario: Page back

- **GIVEN** two items, the newer one with id `n`
- **WHEN** the user calls `news_list_items` with `unreadOnly` `false` and `before` `n`
- **THEN** `structuredContent.items` holds only the older item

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

### Requirement: Star items

`news_set_starred` SHALL require `itemIds` and `starred`, set each item's star, and return `{"marked": <count>}`.

#### Scenario: Star an item

- **WHEN** the user calls `news_set_starred` with an item's id and `starred` `true`
- **THEN** `news_list_items` with `starred` `true` lists it

### Requirement: Unknown ids change nothing

Every tool SHALL act only on the user's own feeds, folders and items. An id that is not the user's SHALL give `Not found: <item|feed|folder> <id>`, and a call with such an id in `itemIds` SHALL change no item.

#### Scenario: One unknown item among several

- **GIVEN** an unread item with id `n`
- **WHEN** the user calls `news_mark_read` with `itemIds` `[n, 999999]`
- **THEN** the client gets the tool error `Not found: item 999999`
- **AND** item `n` stays unread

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

### Requirement: Read a feed filter

`news_get_feed_filter` SHALL require `feedId` and return `{feedId, titleKeywords, bodyKeywords, urlKeywords}`, each a list of keywords, empty when the feed has no filter.

#### Scenario: Read a feed's filter

- **GIVEN** a feed whose filter has the title keyword `deal`
- **WHEN** the user calls `news_get_feed_filter` with its id
- **THEN** the result is `{"feedId": <id>, "titleKeywords": ["deal"], "bodyKeywords": [], "urlKeywords": []}`

#### Scenario: Unknown feed

- **WHEN** the user calls `news_get_feed_filter` or `news_set_feed_filter` with `feedId` `999999`
- **THEN** the client gets the tool error `Not found: feed 999999`

### Requirement: Set a feed filter

`news_set_feed_filter` SHALL require `feedId`, take the three lists (default empty), and replace the feed's filter through News, which marks matching unread items read. With every list empty it SHALL remove the filter. It SHALL return the filter plus `marked`, the number of items marked read. A keyword holding a comma SHALL give `<list> must be a list of keywords without commas`; a list News refuses, News's message.

#### Scenario: Set a filter

- **GIVEN** a feed with unread items `Big deal on laptops` and `Kernel 7.1 released`
- **WHEN** the user calls `news_set_feed_filter` with that `feedId` and `titleKeywords` `["deal"]`
- **THEN** the result has `titleKeywords` `["deal"]` and `marked` `1`
- **AND** `news_list_items` with that `feedId` lists `Kernel 7.1 released` only

#### Scenario: Clear a filter

- **GIVEN** a feed with a filter
- **WHEN** the user calls `news_set_feed_filter` with only that `feedId`
- **THEN** `news_get_feed_filter` returns three empty lists

#### Scenario: A comma in a keyword

- **WHEN** the user calls `news_set_feed_filter` with `bodyKeywords` `["a, b"]`
- **THEN** the client gets the tool error `bodyKeywords must be a list of keywords without commas`
- **AND** the filter does not change

#### Scenario: Too many keywords

- **WHEN** the user calls `news_set_feed_filter` with 101 `titleKeywords`
- **THEN** the client gets the tool error `titleKeywords exceeds max keyword count of 100`

#### Scenario: A write grant does not set filters

- **GIVEN** a user whose grant on `news` is `write`
- **WHEN** the user lists tools
- **THEN** `news_get_feed_filter` is listed and `news_set_feed_filter` is not
