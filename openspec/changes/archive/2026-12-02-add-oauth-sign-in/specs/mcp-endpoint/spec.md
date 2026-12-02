## MODIFIED Requirements

### Requirement: Signed-in users only

Chorus SHALL handle a request only for a signed-in user: signed in by Nextcloud (HTTP Basic with an app password, or a browser session), or, with OAuth on, by a Chorus access token. Any other request SHALL get HTTP 401 with a body `{"message": "..."}`, not a JSON-RPC error, and, with OAuth on, `WWW-Authenticate: Bearer resource_metadata="<url>"`. A request whose `Accept` header contains `html` SHALL instead be redirected to the login page.

#### Scenario: No credentials

- **WHEN** a client POSTs `{"jsonrpc":"2.0","id":0,"method":"ping"}` with `Accept: application/json` and no credentials
- **THEN** the response status is 401
- **AND** the body is a JSON object with a string `message` and no `jsonrpc` member

#### Scenario: No credentials, OAuth on

- **GIVEN** OAuth is on
- **WHEN** a client POSTs `ping` with `Accept: application/json` and no credentials
- **THEN** the response status is 401
- **AND** `WWW-Authenticate` is `Bearer resource_metadata="<url>"`, the absolute URL of `/index.php/apps/chorus/.well-known/oauth-protected-resource`

#### Scenario: No credentials, HTML client

- **GIVEN** a request with no credentials
- **WHEN** it is a POST with `Accept: text/html`
- **THEN** the response status is 303
- **AND** the `Location` header is the login page with `redirect_url=/index.php/apps/chorus/mcp`

#### Scenario: App password

- **WHEN** a client POSTs `ping` with HTTP Basic and an app password of `alice`
- **THEN** the result is `{}`

#### Scenario: Unknown Bearer token

- **GIVEN** OAuth is on
- **WHEN** a client POSTs `ping` with `Authorization: Bearer nope`
- **THEN** the response status is 401

### Requirement: Origin check

A request whose `Origin` header is set and is not a trusted domain of the instance SHALL get HTTP 403 with the JSON-RPC error `-32600` `Origin not allowed` and `id` null. A request without `Origin` SHALL pass this check. Sign-in runs before this check, so an unauthenticated request SHALL get HTTP 401 whatever its `Origin`.

#### Scenario: Untrusted origin

- **WHEN** a signed-in client POSTs with `Origin: https://evil.example`
- **THEN** the response status is 403
- **AND** the body is `{"jsonrpc": "2.0", "id": null, "error": {"code": -32600, "message": "Origin not allowed"}}`

#### Scenario: Untrusted origin without credentials

- **GIVEN** a request with no credentials
- **WHEN** it POSTs with `Origin: https://evil.example` and `Accept: application/json`
- **THEN** the response status is 401, not 403
