## ADDED Requirements

### Requirement: Hints set the grant level

A tool's grant level SHALL follow from its hints: `read` when `readOnly` is true; otherwise `delete` when `destructive` is true; otherwise `write`. Chorus lists and runs a tool only for users whose grant on the app reaches that level (see the `grants` capability).

#### Scenario: Read-only tool

- **GIVEN** a tool with `readOnly` true
- **THEN** its level is `read`

#### Scenario: readOnly overrides destructive

- **GIVEN** a tool with `readOnly` true and `destructive` true
- **THEN** its level is `read`

#### Scenario: Destructive tool

- **GIVEN** a tool with `readOnly` false and `destructive` true
- **THEN** its level is `delete`

#### Scenario: Tool without hints

- **GIVEN** a tool with `readOnly` false and `destructive` false
- **THEN** its level is `write`

## MODIFIED Requirements

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.3.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.3.0`
