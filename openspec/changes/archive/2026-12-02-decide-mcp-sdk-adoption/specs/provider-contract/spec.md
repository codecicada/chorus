## ADDED Requirements

### Requirement: Providers publish tools only

A provider SHALL contribute tools only. The contract SHALL offer no way to publish MCP resources or prompts, and Chorus SHALL advertise neither capability. A provider SHALL expose an object, such as a note, through a read tool.

#### Scenario: Only the tools capability

- **GIVEN** app `demo` publishes a tool `echo`
- **WHEN** a client sends `initialize`
- **THEN** `capabilities` is `{"tools": {"listChanged": false}}`

#### Scenario: No resources

- **GIVEN** app `demo` publishes a tool `echo`
- **WHEN** a client sends `resources/list` with `id` 1
- **THEN** the response is the JSON-RPC error `-32601` with `id` 1
