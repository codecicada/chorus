# provider-contract Specification

## MODIFIED Requirements

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.9.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.9.0`

## ADDED Requirements

### Requirement: Logged arguments

A `ToolDefinition` SHALL carry `loggedArguments`: names of the arguments whose values Chorus may keep in the user's log of tool calls (see the `tool-call-log` capability). It SHALL default to empty, so the calls of a provider that does not set it are logged without a target.

#### Scenario: Not set

- **WHEN** a provider creates a `ToolDefinition` without `loggedArguments`
- **THEN** `loggedArguments` is empty, and a call of the tool is logged without a target

#### Scenario: Set

- **GIVEN** tool `demo_read` with `loggedArguments` `["id"]`
- **WHEN** a client calls it with `{"id": 7, "query": "x"}`
- **THEN** the entry's target is `{"id": 7}`

### Requirement: Invalid logged arguments are dropped

Chorus SHALL drop a tool whose `loggedArguments` is not a list of property names of its input schema, and log a warning naming the tool, the app and the reason.

#### Scenario: A name outside the schema

- **GIVEN** tool `demo_read` with the only property `id` and `loggedArguments` `["path"]`
- **WHEN** a user lists tools
- **THEN** `demo_read` is not listed and one warning names `demo_read` and app `demo`
