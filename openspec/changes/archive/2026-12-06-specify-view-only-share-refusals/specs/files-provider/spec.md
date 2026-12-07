## MODIFIED Requirements

### Requirement: Missing and forbidden paths are tool errors

A path that does not exist SHALL give the tool error `Not found: /<path>`. A path the user may not access or change SHALL give `Not permitted: /<path>`. `files_read` of a file in a share whose content the user may not see SHALL give `Not permitted: /<path>`.

#### Scenario: Path does not exist

- **WHEN** a user calls `files_delete` with path `gone.txt` and the file does not exist
- **THEN** the client gets the tool error `Not found: /gone.txt`

#### Scenario: File in a share whose content the user may not see

- **GIVEN** the file `Shared/secret.md` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `files_read` with path `Shared/secret.md`
- **THEN** the client gets the tool error `Not permitted: /Shared/secret.md` and no content
