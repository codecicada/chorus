## MODIFIED Requirements

### Requirement: One entry per call

Chorus SHALL record every `tools/call` that names a tool, read calls included, as one entry with the user, the time, the client, the tool, the target and the outcome. When a provider is called, the entry SHALL be stored before that, and SHALL get its outcome when the call ends. Recording SHALL NOT change what the client gets.

#### Scenario: A read call

- **WHEN** `alice` calls `files_read` with `{"path": "/a.md"}`
- **THEN** her log has one new entry with tool `files_read`, target `{"path": "/a.md"}` and outcome `ok`

#### Scenario: One search

- **WHEN** `alice` calls `chorus_search`, which searches several apps
- **THEN** her log has one new entry, for `chorus_search`

#### Scenario: A call that has not ended

- **GIVEN** `alice`'s client called `files_write` with `{"path": "/a.md", "content": "x"}`
- **WHEN** the call has not ended, or never does
- **THEN** her log has one entry with tool `files_write`, target `{"path": "/a.md"}` and outcome `started`

### Requirement: Outcomes

The outcome SHALL be `ok` for a result, `error` for an error result, `invalid` for arguments that break the schema or that the provider refuses with `InvalidToolArgumentException`, `refused` for a tool above the user's grant or the client's cap, `unknown` for a tool the user does not have, `failed` for any other exception, and `started` while the provider has not returned. A refused and an unknown tool SHALL give the client the same message.

#### Scenario: Refused tool

- **GIVEN** `alice` has grant `read` on `files`
- **WHEN** her client calls `files_write`
- **THEN** the client gets `Unknown tool: files_write`
- **AND** the entry has tool `files_write` and outcome `refused`

#### Scenario: Unknown tool

- **WHEN** a client calls `my_made_up_name`
- **THEN** the entry has outcome `unknown` and the tool `(unknown)`, and the name the client sent is not stored

#### Scenario: A provider throws

- **GIVEN** tool `demo_echo` throws a `RuntimeException`
- **WHEN** a user calls it
- **THEN** the entry has outcome `failed`

### Requirement: Open transactions

When a call leaves a database transaction open, Chorus SHALL store its outcome once the controller has returned, and its entry too when it could not be stored before the call. Chorus SHALL NOT commit that transaction, and SHALL roll it back only after the controller has returned and only when it is still open then, with a warning in the Nextcloud log that names the tool.

#### Scenario: A provider leaves a transaction open

- **GIVEN** tool `demo_open` begins a transaction and does not end it
- **WHEN** a client calls it
- **THEN** its entry has its final outcome, and the provider's changes are not stored

### Requirement: Audit event

For a tool that is not `readOnly` and whose provider was called, Chorus SHALL, when the call ends, dispatch `OCP\Log\Audit\CriticalActionPerformedEvent` with the user, the client, the tool and the outcome, and without the target. Its message SHALL be constant and its parameters SHALL be strings. A client's name SHALL NOT be able to close the quotes it is shown in.

#### Scenario: A write call

- **GIVEN** the audit app logs critical actions
- **WHEN** `alice`'s client `Laptop` calls `files_write` with `{"path": "/secret.md", "content": "x"}`
- **THEN** the audit log names `alice`, `Laptop`, `files_write` and `ok`
- **AND** the event does not hold `/secret.md`

#### Scenario: Calls that changed nothing

- **WHEN** a client calls `files_read`, or calls `files_write` without the grant for it
- **THEN** Chorus dispatches no audit event
