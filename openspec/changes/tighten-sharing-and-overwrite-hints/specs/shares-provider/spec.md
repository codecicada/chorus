## MODIFIED Requirements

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
