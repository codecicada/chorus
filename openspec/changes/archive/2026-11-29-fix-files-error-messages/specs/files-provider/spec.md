## MODIFIED Requirements

### Requirement: Path must be a string

The provider SHALL refuse a `path` that is not a string with the tool error `path must be a string`, and a `path` that contains a NUL byte with the tool error `path must not contain a NUL byte`.

#### Scenario: Path is a number

- **WHEN** a user calls `files_list` with path `3`
- **THEN** the client gets the tool error `path must be a string`

#### Scenario: Path contains a NUL byte

- **WHEN** a user calls `files_read` with path `a\u0000b`
- **THEN** the client gets the tool error `path must not contain a NUL byte`
- **AND** no file is accessed

### Requirement: files_read reads UTF-8 text of at most 1 MiB

`files_read` SHALL return the file's content as text. A file larger than 1048576 bytes SHALL give the tool error `The file has <size> bytes. This tool reads at most 1048576 bytes.` without reading the content. Content that is not valid UTF-8 SHALL give `Not a UTF-8 text file: /<path>`. A folder SHALL give `Not a file: /<path>`.

#### Scenario: Read a text file

- **GIVEN** the file `a.md` contains `hi`
- **WHEN** a user calls `files_read` with path `a.md`
- **THEN** the client gets the text `hi`

#### Scenario: File too large

- **GIVEN** the file `big.bin` has 1048577 bytes
- **WHEN** a user calls `files_read` with path `big.bin`
- **THEN** the client gets the tool error `The file has 1048577 bytes. This tool reads at most 1048576 bytes.`
- **AND** the content is not read

#### Scenario: Binary content

- **GIVEN** the file `a.bin` contains the bytes `FF FE`
- **WHEN** a user calls `files_read` with path `a.bin`
- **THEN** the client gets the tool error `Not a UTF-8 text file: /a.bin`
