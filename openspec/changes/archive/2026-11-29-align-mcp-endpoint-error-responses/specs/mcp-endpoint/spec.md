## MODIFIED Requirements

### Requirement: Signed-in users only

Nextcloud SHALL sign the user in before Chorus handles a request; clients use HTTP Basic auth with an app password. A request without valid credentials SHALL get HTTP 401, answered by Nextcloud with its own body `{"message": "..."}`, not a JSON-RPC error. A request whose `Accept` header contains `html` SHALL instead be redirected to the login page.

#### Scenario: No credentials

- **WHEN** a client POSTs `{"jsonrpc":"2.0","id":0,"method":"ping"}` with `Accept: application/json` and no credentials
- **THEN** the response status is 401
- **AND** the body is a JSON object with a string `message` and no `jsonrpc` member

#### Scenario: No credentials, HTML client

- **GIVEN** a request with no credentials
- **WHEN** it is a POST with `Accept: text/html`
- **THEN** the response status is 303
- **AND** the `Location` header is the login page with `redirect_url=/index.php/apps/chorus/mcp`

### Requirement: Origin check

A request whose `Origin` header is set and is not a trusted domain of the instance SHALL get HTTP 403 with the JSON-RPC error `-32600` `Origin not allowed` and `id` null. A request without `Origin` SHALL pass this check. Nextcloud's sign-in runs before this check, so an unauthenticated request SHALL get Nextcloud's HTTP 401 whatever its `Origin`.

#### Scenario: Untrusted origin

- **WHEN** a signed-in client POSTs with `Origin: https://evil.example`
- **THEN** the response status is 403
- **AND** the body is `{"jsonrpc": "2.0", "id": null, "error": {"code": -32600, "message": "Origin not allowed"}}`

#### Scenario: Untrusted origin without credentials

- **GIVEN** a request with no credentials
- **WHEN** it POSTs with `Origin: https://evil.example` and `Accept: application/json`
- **THEN** the response status is 401, not 403

### Requirement: MCP-Protocol-Version header

A request whose `MCP-Protocol-Version` header is set to a version not in the supported list SHALL get HTTP 400 with the JSON-RPC error `-32600` `Unsupported MCP-Protocol-Version: <version>`. A request without the header SHALL pass this check. An `initialize` request (with an `id`) SHALL ignore the header, because it negotiates the version in its body. The body is parsed before this check, so a body that is not JSON gets the `-32700` parse error whatever the header.

#### Scenario: Unsupported version header

- **WHEN** a signed-in client POSTs `ping` with `MCP-Protocol-Version: 2024-11-05`
- **THEN** the response status is 400
- **AND** the error message is `Unsupported MCP-Protocol-Version: 2024-11-05`

#### Scenario: initialize with an unsupported version header

- **GIVEN** a signed-in client
- **WHEN** it sends `initialize` with `MCP-Protocol-Version: 2024-11-05` and `protocolVersion` `2024-11-05`
- **THEN** the response status is 200
- **AND** the result's `protocolVersion` is `2025-11-25`

#### Scenario: Malformed body with an unsupported version header

- **GIVEN** a signed-in client
- **WHEN** it POSTs the body `{not json` with `MCP-Protocol-Version: 2024-11-05`
- **THEN** the response status is 400
- **AND** the error code is `-32700`
