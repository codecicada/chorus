## ADDED Requirements

### Requirement: Content a share withholds

A tool that reads the content of a file in a share whose content the user may not see SHALL refuse it with a tool error, as Nextcloud's WebDAV does, and SHALL write nothing first. The user may not see the content when the share has download disabled and the admin setting `shareapi_allow_view_without_download` is off (`IShare::canSeeContent()` is false).

#### Scenario: Download disabled, view without download off

- **GIVEN** `bob` shares `secret.md` with `alice` with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** `alice` calls `files_read` on `secret.md`
- **THEN** the result is an error and holds none of the file's content

#### Scenario: Download disabled, view without download on

- **GIVEN** `bob` shares `secret.md` with `alice` with download disabled, and `shareapi_allow_view_without_download` is on
- **WHEN** `alice` calls `files_read` on `secret.md`
- **THEN** the client gets the file's content
