## MODIFIED Requirements

### Requirement: Signed-in users only

Chorus SHALL handle a request only for a signed-in user, and only if it carries an `Authorization` header of scheme `Basic` (an app password) or `Bearer` (with OAuth on, a Chorus access token). A browser session alone SHALL NOT suffice. Any other request SHALL get HTTP 401 with a body `{"message": "..."}`, not a JSON-RPC error, and, with OAuth on, `WWW-Authenticate: Bearer resource_metadata="<url>"`. If its `Accept` header contains `html`, it SHALL instead be redirected to the login page.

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

#### Scenario: Browser session without credentials

- **GIVEN** `alice` signed in to Nextcloud through the login form
- **WHEN** a client POSTs `ping` with `Accept: application/json`, her session cookie and no `Authorization` header
- **THEN** the response status is 401
- **AND** the body is a JSON object with a string `message` and no `jsonrpc` member

#### Scenario: App password

- **WHEN** a client POSTs `ping` with HTTP Basic and an app password of `alice`
- **THEN** the result is `{}`

#### Scenario: Unknown Bearer token

- **GIVEN** OAuth is on
- **WHEN** a client POSTs `ping` with `Authorization: Bearer nope`
- **THEN** the response status is 401
