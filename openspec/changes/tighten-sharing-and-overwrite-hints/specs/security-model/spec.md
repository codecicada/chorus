## ADDED Requirements

### Requirement: Destructive hints of bundled tools

A bundled provider SHALL set `destructive` on a tool that deletes data, replaces data the client cannot restore with the provider's own tools, or hands data to another person. A change the client can undo with the provider's tools, such as a rename, a move or marking chosen items read, SHALL NOT need `destructive`.

#### Scenario: Sharing hands data to another person

- **WHEN** a user lists tools
- **THEN** `files_sharing_share` and `files_sharing_update_share` carry `destructiveHint` `true`

#### Scenario: Restorable changes stay at write

- **WHEN** a user lists tools
- **THEN** `news_rename_feed`, `news_move_feed`, `news_mark_read` and `deck_move_card` carry `destructiveHint` `false`

#### Scenario: Unrestorable bulk change

- **WHEN** a user lists tools
- **THEN** `news_mark_all_read` carries `destructiveHint` `true`
