## MODIFIED Requirements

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
