## MODIFIED Requirements

### Requirement: Authorization server metadata

With OAuth on, `GET <issuer>/.well-known/openid-configuration` SHALL return, without sign-in, RFC 8414 metadata: `issuer`, the endpoint URLs, `response_types_supported` `["code"]`, `grant_types_supported` `["authorization_code", "refresh_token"]`, `code_challenge_methods_supported` `["S256"]`, `token_endpoint_auth_methods_supported` `["none"]`, `scopes_supported` `["mcp"]` and `client_id_metadata_document_supported` `true`.

#### Scenario: PKCE is advertised

- **GIVEN** OAuth is on
- **WHEN** a client GETs `<issuer>/.well-known/openid-configuration`
- **THEN** `issuer` is the issuer
- **AND** `code_challenge_methods_supported` is `["S256"]`
- **AND** `registration_endpoint` is the absolute URL of `/index.php/apps/chorus/oauth/register`
- **AND** `client_id_metadata_document_supported` is `true`

### Requirement: Client registration

While registration is on, `POST /index.php/apps/chorus/oauth/register` SHALL register a public client from RFC 7591 JSON, without sign-in. Each redirect URI SHALL be absolute, without a fragment, and `https` or `http` on `localhost`, `127.0.0.1` or `[::1]`. Chorus SHALL answer 201 with a new `client_id` and the stored metadata, `token_endpoint_auth_method` `none`. Bad metadata SHALL get 400 with `invalid_redirect_uri` or `invalid_client_metadata`.

#### Scenario: Register a client

- **GIVEN** OAuth is on
- **WHEN** a client POSTs `{"client_name": "Desk", "redirect_uris": ["http://127.0.0.1:33418/callback"]}`
- **THEN** the response status is 201
- **AND** the body holds a new `client_id`, `client_name` `Desk` and that redirect URI

#### Scenario: Refused redirect URI

- **WHEN** a client registers the redirect URI `http://example.com/callback`
- **THEN** the response status is 400 with `error` `invalid_redirect_uri`

#### Scenario: Confidential client refused

- **WHEN** a client registers with `token_endpoint_auth_method` `client_secret_basic`
- **THEN** the response status is 400 with `error` `invalid_client_metadata`

## ADDED Requirements

### Requirement: Registration switch

Dynamic registration SHALL be on unless the boolean app config `oauth_registration_enabled` of `chorus` is false. An admin SHALL switch it on the admin page, with occ, or with `registration` in `POST /ocs/v2.php/apps/chorus/api/v1/oauth`, under the OAuth switch's password confirmation; `GET` SHALL return it beside `enabled`. While it is off, `/oauth/register` SHALL answer 404, the metadata SHALL leave out `registration_endpoint`, and registered clients SHALL keep working.

#### Scenario: Admin turns registration off

- **GIVEN** admin `root` confirmed the password
- **WHEN** `root` sends `POST /api/v1/oauth` with `enabled=true` and `registration=false`
- **THEN** the response holds `enabled` `true` and `registration` `false`
- **AND** a non-admin who sends the same request gets 403

#### Scenario: Registration off

- **GIVEN** OAuth is on, client `Desk` was registered, and then registration was turned off
- **WHEN** a client POSTs a registration
- **THEN** the response status is 404
- **AND** the metadata has no `registration_endpoint`
- **AND** `Desk` can still sign in and refresh its tokens

### Requirement: Document URL

A `client_id` that starts with `https://` SHALL be the URL of the client's metadata document. It SHALL have at most 2000 plain RFC 3986 characters, no userinfo, query or fragment, a path other than `/` without `.` or `..` segments, and a host that is neither local nor the instance's own. Any other such `client_id` SHALL get an error page.

#### Scenario: Refused document URL

- **WHEN** `alice` opens an authorization request with `client_id` `https://app.example/`
- **THEN** the response status is 400 and nothing redirects

### Requirement: Document fetch

At each authorization request with a document URL, Chorus SHALL fetch the document without following redirects, with a 5 second timeout, refusing local addresses, a status other than 200 and a body over 5120 bytes; a failure SHALL get an error page and no redirect. A user SHALL cause at most 60 fetches an hour. The consent post and the token and refresh requests SHALL use the client as last fetched and SHALL NOT fetch.

#### Scenario: Document cannot be fetched

- **GIVEN** `https://app.example/client.json` answers 404
- **WHEN** `alice` opens an authorization request with that `client_id`
- **THEN** the response status is 400, the page says the client's metadata could not be fetched, and nothing redirects

### Requirement: Document contents

The document SHALL be a JSON object whose `client_id` equals the URL exactly, with `redirect_uris` as for registration and no `client_secret` or `client_secret_expires_at`. Present auth methods SHALL allow `none`, `grant_types` SHALL hold `authorization_code` and only supported types, and `response_types` SHALL hold `code`. `client_name`, or else the URL's host, SHALL name the client. Any other document SHALL get an error page and no redirect.

#### Scenario: Invalid document

- **GIVEN** the document at `https://app.example/client.json` has `client_id` `https://other.example/client.json`
- **WHEN** `alice` opens an authorization request with `https://app.example/client.json`
- **THEN** the response status is 400 and nothing redirects

#### Scenario: Shared-secret client

- **GIVEN** the document at `https://app.example/client.json` has `token_endpoint_auth_method` `client_secret_basic`
- **WHEN** `alice` opens an authorization request with that `client_id`
- **THEN** the response status is 400 and nothing redirects

### Requirement: Document clients at the token endpoint

The token and refresh requests SHALL accept a document URL as `client_id` for a client Chorus fetched, and SHALL answer `invalid_client` for one it never fetched.

#### Scenario: Sign in with a metadata document

- **GIVEN** OAuth is on and a valid document at `https://app.example/client.json`
- **WHEN** `alice` approves an authorization request with that URL as `client_id`, and the client exchanges the code with the same `client_id`
- **THEN** the client gets an access token and a refresh token
- **AND** a refresh with that `client_id` works without fetching the document

#### Scenario: Unknown document client at the token endpoint

- **WHEN** a client posts a code with `client_id` `https://never.example/client.json`
- **THEN** the response status is 400 with `error` `invalid_client`

### Requirement: Consent page names the client

The consent page SHALL name the client and the redirect host, and for a document client also the `client_id` host. When every redirect URI of the client is on `localhost`, `127.0.0.1` or `[::1]`, it SHALL say that the client returns to the user's own computer.

#### Scenario: Consent page for a document client

- **GIVEN** a document at `https://app.example/client.json` with `client_name` `Desk` and only the redirect URI `http://127.0.0.1:33418/callback`
- **WHEN** `alice` opens a valid authorization request with that URL as `client_id`
- **THEN** the page names `Desk`, the `client_id` host `app.example` and the redirect host `127.0.0.1`
- **AND** it says that the client returns to the user's own computer
