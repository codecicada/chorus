## MODIFIED Requirements

### Requirement: Tools with honest hints

The provider SHALL publish `list_feeds`, `list_items`, `read_item` and `get_feed_filter` readOnly; `mark_read`, `mark_unread`, `set_starred`, `rename_feed`, `move_feed` and `rename_folder` idempotent; `mark_all_read` and `set_feed_filter` destructive and idempotent; `add_feed` and `create_folder` as plain writes; and `delete_feed` and `delete_folder` destructive.

#### Scenario: Tool list and hints

- **WHEN** a user with the News app enabled lists tools
- **THEN** the News tools are `news_list_feeds`, `news_list_items`, `news_read_item`, `news_mark_read`, `news_mark_all_read`, `news_mark_unread`, `news_set_starred`, `news_add_feed`, `news_rename_feed`, `news_move_feed`, `news_delete_feed`, `news_get_feed_filter`, `news_set_feed_filter`, `news_create_folder`, `news_rename_folder` and `news_delete_folder`
- **AND** their `[readOnly, destructive]` hints are `list_feeds [true, false]`, `list_items [true, false]`, `read_item [true, false]`, `mark_read [false, false]`, `mark_all_read [false, true]`, `mark_unread [false, false]`, `set_starred [false, false]`, `add_feed [false, false]`, `rename_feed [false, false]`, `move_feed [false, false]`, `delete_feed [false, true]`, `get_feed_filter [true, false]`, `set_feed_filter [false, true]`, `create_folder [false, false]`, `rename_folder [false, false]`, `delete_folder [false, true]`

## ADDED Requirements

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
