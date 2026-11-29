## MODIFIED Requirements

### Requirement: ToolResult

A provider SHALL return a `ToolResult` built with `text()`, `data()`, `list()` or `error()`. `data()` and `list()` SHALL give `structuredContent` and the same JSON as text. `data()` SHALL wrap a non-empty list as `{"items": [...]}`. `list()` SHALL always give `{"items": [...]}`, even for an empty list. `error()` SHALL set `isError: true`.

#### Scenario: Text result

- **WHEN** a provider returns `ToolResult::text('hello')`
- **THEN** the client gets `{"content": [{"type": "text", "text": "hello"}]}`

#### Scenario: Data result

- **WHEN** a provider returns `ToolResult::data(['path' => '/a', 'size' => 3])`
- **THEN** `structuredContent` is `{"path": "/a", "size": 3}`
- **AND** the text content is `{"path":"/a","size":3}`
- **AND** the result has no `isError`

#### Scenario: List data is wrapped

- **WHEN** a provider returns `ToolResult::data([1, 2])`
- **THEN** `structuredContent` is `{"items": [1, 2]}`

#### Scenario: Empty data

- **WHEN** a provider returns `ToolResult::data([])`
- **THEN** `structuredContent` and the text content are both `{}`

#### Scenario: List result

- **WHEN** a provider returns `ToolResult::list([1, 2])`
- **THEN** `structuredContent` is `{"items": [1, 2]}`
- **AND** the text content is `{"items":[1,2]}`
- **AND** the result has no `isError`

#### Scenario: Empty list result

- **WHEN** a provider returns `ToolResult::list([])`
- **THEN** `structuredContent` and the text content are both `{"items":[]}`

#### Scenario: List keys are dropped

- **WHEN** a provider returns `ToolResult::list(['a' => 1, 'b' => 2])`
- **THEN** `structuredContent` is `{"items": [1, 2]}`

#### Scenario: Error result

- **WHEN** a provider returns `ToolResult::error('Not found: /x')`
- **THEN** the client gets `{"content": [{"type": "text", "text": "Not found: /x"}], "isError": true}`

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.2.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.2.0`
