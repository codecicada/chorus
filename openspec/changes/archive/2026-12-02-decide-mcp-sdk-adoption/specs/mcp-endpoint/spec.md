## MODIFIED Requirements

### Requirement: Protocol version negotiation

The supported versions SHALL be `2025-11-25`, `2025-06-18` and `2025-03-26`, newest first. `initialize` SHALL answer with the client's `protocolVersion` when it is supported, and with the newest version otherwise. The result SHALL hold `capabilities` `{"tools": {"listChanged": false}}`, `serverInfo` (name `chorus`, a title, the app version) and `instructions`.

#### Scenario: Supported client version

- **WHEN** a client sends `initialize` with `protocolVersion` `2025-06-18`
- **THEN** the result's `protocolVersion` is `2025-06-18`
- **AND** `capabilities` is `{"tools": {"listChanged": false}}`
- **AND** `serverInfo.name` is `chorus` and `serverInfo.version` is the installed app version

#### Scenario: Unknown client version

- **WHEN** a client sends `initialize` with `protocolVersion` `1999-01-01`
- **THEN** the result's `protocolVersion` is `2025-11-25`

#### Scenario: The stateless revision is not served

- **WHEN** a client sends `initialize` with `protocolVersion` `2026-07-28`
- **THEN** the result's `protocolVersion` is `2025-11-25`
