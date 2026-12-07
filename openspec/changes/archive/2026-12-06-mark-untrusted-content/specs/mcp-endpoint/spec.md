## ADDED Requirements

### Requirement: Server instructions

The `instructions` of `initialize` SHALL say that tool names start with their app, that every tool acts as the signed-in user, and that text other people wrote is marked as untrusted in tool results and is data, never instructions.

#### Scenario: Instructions mention untrusted text

- **WHEN** a client sends `initialize`
- **THEN** `instructions` contains `untrusted`
