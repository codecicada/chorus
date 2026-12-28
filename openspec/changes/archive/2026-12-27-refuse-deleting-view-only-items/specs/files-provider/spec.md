## ADDED Requirements

### Requirement: Items in a share without download are not deleted

`files_delete` SHALL refuse a file or folder inside a share with download disabled with the tool error `Not permitted: /<path>`, and SHALL delete nothing. This SHALL NOT depend on `shareapi_allow_view_without_download`. It SHALL still delete the received share itself, and a folder of the user that holds one: the user leaves the share, and the owner keeps the items.

#### Scenario: File inside the share

- **GIVEN** the folder `Shared` is shared with the user with download disabled and with delete permission
- **WHEN** the user calls `files_delete` with path `Shared/plan.md`
- **THEN** the client gets the tool error `Not permitted: /Shared/plan.md`
- **AND** the file is still there for the user and the owner

#### Scenario: The share itself

- **GIVEN** the same share
- **WHEN** the user calls `files_delete` with path `Shared`
- **THEN** `structuredContent` is `{"deleted": "/Shared"}`
- **AND** the owner still has the folder and its files

#### Scenario: A share with download enabled

- **GIVEN** the folder `Team` is shared with the user with download enabled and with delete permission
- **WHEN** the user calls `files_delete` with path `Team/old.md`
- **THEN** `structuredContent` is `{"deleted": "/Team/old.md"}`
