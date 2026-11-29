## MODIFIED Requirements

### Requirement: Tool naming

Chorus SHALL publish a tool as `<appId>_<name>`. The provider's tool name SHALL match `^[a-z0-9][a-z0-9_]{0,47}$`. The public name SHALL match `^[a-z0-9][a-z0-9_]*$` and be at most 64 characters. Chorus SHALL drop, and log a warning for, a tool whose name or public name does not match and an entry that is not a `ToolDefinition`.

#### Scenario: Prefixing

- **WHEN** app `deck` publishes a tool `create_card`
- **THEN** clients see it as `deck_create_card`

#### Scenario: Invalid entries are dropped

- **GIVEN** app `demo` returns a valid tool `echo`, a tool named `Bad Name` and a value that is not a `ToolDefinition`
- **WHEN** a user lists tools
- **THEN** only `demo_echo` is listed
- **AND** Chorus logs a warning for each dropped entry

#### Scenario: Public name longer than 64 characters

- **GIVEN** app `abcdefghijklmnopqrst` (20 characters) returns the tool `echo` and a tool whose name is 44 characters long
- **WHEN** a user lists tools
- **THEN** only `abcdefghijklmnopqrst_echo` is listed
- **AND** Chorus logs a warning for the 65-character public name

#### Scenario: Public name of exactly 64 characters

- **GIVEN** app `abcdefghijklmnopqrst` returns a tool whose name is 43 characters long
- **WHEN** a user lists tools
- **THEN** its 64-character public name is listed

### Requirement: App id check

Chorus SHALL ignore, and log a warning for, a provider whose app id does not match `^[a-z][a-z0-9_]{0,62}[a-z0-9]$` (Nextcloud's app id rule, at most 64 characters).

#### Scenario: Invalid app id

- **WHEN** a provider is registered for the app id `My-App`
- **THEN** none of its tools are listed or callable
- **AND** Chorus logs a warning

#### Scenario: App id that starts with an underscore

- **WHEN** a provider is registered for the app id `_demo`
- **THEN** none of its tools are listed or callable
- **AND** Chorus logs a warning

#### Scenario: App id that ends with an underscore

- **WHEN** a provider is registered for the app id `demo_`
- **THEN** none of its tools are listed
- **AND** Chorus logs a warning

### Requirement: Duplicate tool names

When one app publishes the same public name twice, Chorus SHALL keep the first one and drop the others with a warning. When tools of two or more apps in one user's tool list have the same public name, Chorus SHALL drop all of them, whatever order the apps registered in, and log a warning that names the public name and every app. Only apps that the user has enabled and whose provider listed its tools take part.

#### Scenario: A provider publishes the same tool twice

- **GIVEN** app `demo` returns the tool `echo` twice
- **WHEN** a user lists tools
- **THEN** `demo_echo` is listed once
- **AND** Chorus logs a warning

#### Scenario: Two apps produce the same public name

- **GIVEN** app `deck` returns the tool `board_list` and app `deck_board` returns the tool `list`
- **WHEN** a user lists tools
- **THEN** no `deck_board_list` tool is listed
- **AND** a call to `deck_board_list` is refused as an unknown tool
- **AND** Chorus logs a warning naming `deck` and `deck_board`

#### Scenario: Only the user's apps take part

- **GIVEN** app `deck` returns the tool `board_list` and app `deck_board` returns the tool `list`
- **AND** app `deck_board` is not enabled for user `alice`
- **WHEN** `alice` lists tools
- **THEN** `deck_board_list` from app `deck` is listed

#### Scenario: Registration order does not matter

- **GIVEN** app `deck_board` registers before app `deck`, with the same tools as above
- **WHEN** a user lists tools
- **THEN** no `deck_board_list` tool is listed

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.2.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.2.0`
