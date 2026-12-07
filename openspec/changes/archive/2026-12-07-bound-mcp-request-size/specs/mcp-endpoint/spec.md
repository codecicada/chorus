## ADDED Requirements

### Requirement: Request size

Chorus SHALL read at most 8388608 bytes (8 MiB) of a request body, plus one byte to detect a larger one. A body larger than 8388608 bytes SHALL get HTTP 413 with the JSON-RPC error `-32600` `Request too large` and `id` null, and SHALL NOT be parsed. The check SHALL run after sign-in and the Origin check, so an unauthenticated request gets 401 and an untrusted Origin gets 403 whatever the body size. A server limit below 8 MiB, such as PHP's `post_max_size`, MAY refuse a body first.

#### Scenario: Body over 8 MiB

- **WHEN** a signed-in client POSTs a body of 8388609 bytes
- **THEN** the response status is 413
- **AND** the body is `{"jsonrpc": "2.0", "id": null, "error": {"code": -32600, "message": "Request too large"}}`

#### Scenario: Body of exactly 8 MiB

- **WHEN** a signed-in client POSTs a valid JSON-RPC request of 8388608 bytes
- **THEN** Chorus parses and serves it

#### Scenario: Body over 8 MiB without credentials

- **GIVEN** a request with no credentials
- **WHEN** it POSTs a body of 8388609 bytes with `Accept: application/json`
- **THEN** the response status is 401, not 413
