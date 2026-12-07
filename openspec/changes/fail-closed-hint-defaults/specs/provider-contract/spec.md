## MODIFIED Requirements

### Requirement: ToolDefinition

A `ToolDefinition` SHALL carry a name, a title, a description, an input schema, the hints `readOnly`, `destructive`, `idempotent` and `openWorld`, and `untrusted`: result field paths that may hold text by someone other than the user. `readOnly` and `idempotent` SHALL default to false, `untrusted` to empty, `destructive` and `openWorld` to `not readOnly`. A path SHALL name a `structuredContent` field, `[]` marking list items (`items[].message`); `*` SHALL mean the whole result.

#### Scenario: Hints default to false

- **WHEN** a provider creates a `ToolDefinition` without hints
- **THEN** `readOnly` and `idempotent` are false
- **AND** `untrusted` is empty

#### Scenario: Write tool without hints

- **WHEN** a provider creates a `ToolDefinition` without hints
- **THEN** `destructive` and `openWorld` are true

#### Scenario: Read-only tool without other hints

- **WHEN** a provider creates a `ToolDefinition` with `readOnly` true and no other hint
- **THEN** `destructive`, `idempotent` and `openWorld` are false

#### Scenario: Explicit hints win

- **WHEN** a provider creates a `ToolDefinition` with `destructive` false and `openWorld` false
- **THEN** `destructive` and `openWorld` are false

### Requirement: Hints map to MCP annotations

Chorus SHALL publish the annotations `title` (the tool title), `readOnlyHint` (= readOnly), `destructiveHint` (= destructive and not readOnly), `idempotentHint` (= idempotent or readOnly) and `openWorldHint` (= openWorld).

#### Scenario: A read-only tool

- **GIVEN** a tool with title `Echo`, `readOnly` true and the other hints left out
- **WHEN** a user lists tools
- **THEN** its annotations are `{"title": "Echo", "readOnlyHint": true, "destructiveHint": false, "idempotentHint": true, "openWorldHint": false}`

#### Scenario: A destructive, idempotent tool

- **GIVEN** a tool with `readOnly` false, `destructive` true and `idempotent` true
- **WHEN** a user lists tools
- **THEN** `readOnlyHint` is false, `destructiveHint` is true and `idempotentHint` is true

#### Scenario: readOnly overrides destructive

- **GIVEN** a tool with `readOnly` true and `destructive` true
- **WHEN** a user lists tools
- **THEN** `destructiveHint` is false

#### Scenario: An open-world tool

- **GIVEN** a tool with `openWorld` true
- **WHEN** a user lists tools
- **THEN** `openWorldHint` is true

#### Scenario: A write tool without hints

- **GIVEN** a tool with no hints
- **WHEN** a user lists tools
- **THEN** `readOnlyHint` is false, `destructiveHint` is true, `idempotentHint` is false and `openWorldHint` is true

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.7.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.7.0`

### Requirement: Hints set the grant level

A tool's grant level SHALL follow from its hints, after defaults: `read` when `readOnly` is true; otherwise `delete` when `destructive` is true; otherwise `write`. Chorus lists and runs a tool only for users whose grant on the app reaches that level (see the `grants` capability).

#### Scenario: Read-only tool

- **GIVEN** a tool with `readOnly` true
- **THEN** its level is `read`

#### Scenario: readOnly overrides destructive

- **GIVEN** a tool with `readOnly` true and `destructive` true
- **THEN** its level is `read`

#### Scenario: Destructive tool

- **GIVEN** a tool with `readOnly` false and `destructive` true
- **THEN** its level is `delete`

#### Scenario: Non-destructive write tool

- **GIVEN** a tool with `readOnly` false and `destructive` false
- **THEN** its level is `write`

#### Scenario: Tool without hints

- **GIVEN** a tool with no hints
- **THEN** its level is `delete`

## ADDED Requirements

### Requirement: Bundled tools state their hints

Every bundled write tool SHALL state `destructive` and `openWorld` where they are false, so the defaults change no bundled tool's level or annotations.

#### Scenario: Bundled hints are unchanged

- **WHEN** the bundled providers list their tools
- **THEN** each tool's `readOnly`, `destructive`, `idempotent` and `openWorld` equal their values under contract 0.6.0, for example `files_write` destructive and closed-world, `files_create_folder` neither
