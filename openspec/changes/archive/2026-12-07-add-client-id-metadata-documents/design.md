# Design

## Context

Chorus registers public clients through RFC 7591 (`ClientRegistration`) and looks them up by `client_id` in `chorus_oauth_clients`; codes and tokens carry that `client_id` in 64-character columns. `AuthorizationRequest::from()` resolves the client for both the authorization request and the consent post. The Client ID Metadata Document draft (draft-ietf-oauth-client-id-metadata-document-03) lets a client use an `https` URL as its `client_id`; the server fetches the JSON document at that URL. The MCP authorization spec (2025-11-25) puts documents before dynamic registration. `news_add_feed` already guards a server-side fetch with `IRemoteHostValidator` and Nextcloud's HTTP client, which refuses local addresses.

## Decision

- **Identifiers.** A `client_id` that starts with `https://` is a document URL. Chorus stores its client under `sha256(url)` in hex, 64 characters, which cannot collide with the 32-character registered ids. Codes, tokens and the token endpoint map the URL to that id. No migration. Scenario: "Sign in with a metadata document".
- **Where the fetch happens.** A new `ClientResolver` in `lib/OAuth/` extends the lookup seam of `AuthorizationRequest::from()`. The authorization request (GET) fetches and stores the document every time, so changes take effect at the next sign-in. The consent post and the token and refresh requests use the stored client and never fetch. Scenario: "Sign in with a metadata document".
- **URL shape.** `https`, at most 2000 plain RFC 3986 characters, no userinfo, no fragment, no query, a path other than `/`, no `.` or `..` segment, and not the instance's own host. Scenario: "Refused document URL".
- **Fetch.** Through `IClientService` with local addresses refused, after `IRemoteHostValidator`; `Accept: application/json`, no redirects, a 5 second timeout, at most 5120 bytes, status 200 only, any content type. Each user may cause 60 fetches an hour (`ILimiter`). Scenario: "Document cannot be fetched".
- **Validation.** A JSON object whose `client_id` equals the URL exactly; no `client_secret` or `client_secret_expires_at`; `token_endpoint_auth_method`, if present, `none`; `token_endpoint_auth_methods_supported`, if present, holding `none`; `grant_types`, if present, holding `authorization_code` and nothing Chorus does not support; `response_types`, if present, holding `code`; `redirect_uris` as for registration. `client_name` defaults to the URL's host. Scenario: "Invalid document".
- **Errors.** Every failure at the authorization request is an error page, never a redirect, as the draft requires. A document client unknown at the token endpoint gets `invalid_client`.
- **Consent.** The page names the client, the `client_id` host and the redirect host, and warns when every redirect URI is on a loopback host. Scenario: "Consent page for a document client".
- **Registration switch.** `oauth_registration_enabled`, default true, read by `OAuthConfig`; the admin API `POST /api/v1/oauth` takes an optional `registration` beside `enabled`, under the same password confirmation; the admin page gets a checkbox. Off, `/oauth/register` answers 404 and the metadata leaves out `registration_endpoint`. Registered clients keep working. Scenario: "Registration off".

## Consequences

- Clients that support documents sign in without registering, and an admin can turn registration off.
- A signed-in user can make Chorus fetch a public `https` URL, rate limited and capped.
- A document client row is refreshed at each sign-in and cleaned up by the daily job like any other client.
- Smoke fetches a test document from the repository's `main` on GitHub, so that check runs only once the document is on `main`, and needs network access.

## Alternatives

- Widen the `client_id` columns: a migration and an index on long text, for no gain over a hash.
- Fetch at the token endpoint too: an outage of the client's site would break refreshes; the draft keeps established trust through transient failures.
- Cache by `Cache-Control`: more state for little gain, since a fetch happens only at sign-in.
- A loopback allowance for tests: a code path that weakens the checks. Rejected.
