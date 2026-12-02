# Design

## Context

The seam is `McpController::handle()`. Today Nextcloud signs the user in before it runs, with
HTTP Basic and an app password, and answers any other request with its own 401.

The MCP authorization specification (`2025-11-25`) makes the MCP server an OAuth 2.1 resource
server:

- It serves Protected Resource Metadata (RFC 9728) and names it in a `WWW-Authenticate` header
  on 401.
- Clients find the authorization server's metadata through RFC 8414 or OpenID Connect
  discovery. For an issuer with a path, the last URL they try is
  `<issuer>/.well-known/openid-configuration`.
- Clients MUST use PKCE and MUST refuse a server whose metadata lacks
  `code_challenge_methods_supported`.
- Clients send the `resource` parameter (RFC 8707). The server MUST accept only tokens issued
  for itself.
- Client registration: Client ID Metadata Documents (SHOULD), Dynamic Client Registration
  (RFC 7591, MAY), or pre-registration.

What Nextcloud offers, read from its source on 34 and 35:

- The `oauth2` app has authorize and token endpoints only: no PKCE, no metadata, no
  registration (an admin adds each client), and no `resource`. Its access tokens are ordinary
  Nextcloud tokens that open every API of the account.
- Apps may answer `/.well-known/<service>`, one segment only, through `IHandler`. They cannot
  answer the path-suffixed URLs that RFC 8414 and RFC 9728 build for a resource or issuer with a
  path. App routes can include `/.well-known/...` under the app's own path.
- `Session::tryTokenLogin()` ignores a Bearer token it does not know, and the request goes on
  without a user. A `#[PublicPage]` controller then runs, and `IUserSession::setVolatileActiveUser()`
  signs in a user for this request only. HTTP Basic still signs in before the controller.

## Decision

1. **Chorus is the authorization server.** `lib/OAuth/` implements the authorization code grant
   with PKCE `S256` only, public clients only (no client secrets), and refresh tokens. The
   issuer is the absolute URL of `/index.php/apps/chorus`. Metadata is served at
   `<issuer>/.well-known/openid-configuration`, a URL clients try and Nextcloud routes on every
   web server (scenario "Authorization server metadata").
2. **Chorus tokens, not Nextcloud tokens.** Access and refresh tokens are 32 random bytes,
   stored only as SHA-256 hashes, and are accepted only by the MCP endpoint ("Bearer token at
   the endpoint"). No Nextcloud token is created, so a leaked Chorus token cannot reach WebDAV or
   OCS. Access tokens last one hour, refresh tokens 30 days, and they rotate on use ("Refresh").
   A refresh token used twice revokes its whole grant ("Refresh token reuse").
3. **Dynamic registration only**, for public clients whose redirect URIs are `https` or
   loopback `http` ("Client registration"). It is open to anyone, as RFC 7591 allows, and
   rate-limited by Nextcloud's anonymous rate limit. A registered client can do nothing until a
   user consents. A client older than a day with no live code or token is removed ("Cleanup");
   a client whose tokens all ran out registers again.
4. **Consent after the Nextcloud login.** `/oauth/authorize` is a normal signed-in page.
   Nextcloud's login, including two-factor authentication, runs before it. The page names the
   client and the host it redirects to. Approval needs Nextcloud's CSRF token ("Consent").
   Only users for whom Chorus is enabled can approve.
5. **The endpoint signs in itself.** `POST /mcp` becomes `#[PublicPage]`. A user Nextcloud
   already signed in (app password or browser session) goes through as before. Otherwise, with
   OAuth on, a valid Bearer access token signs in its user with `setVolatileActiveUser()`.
   Anything else gets 401 with `WWW-Authenticate: Bearer resource_metadata="..."` when OAuth is
   on, and the same body and login redirect Nextcloud gave before. Refused tokens are not
   throttled: codes and tokens have about 285 bits, and Nextcloud's brute-force delay would slow
   every request from the address, including clients with an expired token and app-password
   clients behind the same address.
6. **Off by default** (`oauth_enabled`, a boolean app config key), switched on the admin page or
   with `occ config:app:set chorus oauth_enabled --value=true --type=boolean`. When off, the
   OAuth routes answer 404 and Bearer tokens are refused, so an upgrade changes nothing
   ("OAuth switch").

New pieces, each with the scenario that needs it:

- Migration `Version001400`: tables `chorus_oauth_clients`, `chorus_oauth_codes` and
  `chorus_oauth_tokens` ("Client registration", "Consent", "Token request").
- `OAuthController` (metadata, register, authorize, consent, token).
- `OAuthCleanup`, a daily background job ("Cleanup").
- `chorus:oauth:revoke <user>`, an occ command ("Revoke a user's tokens").
- A listener on `UserDeletedEvent` that removes the user's codes and tokens ("Deleted user").
- `OAuthSettingsController` and a switch on the admin page ("OAuth switch").

## Consequences

- No new dependency. Chorus keeps its own handler, as decided in `decide-mcp-sdk-adoption`.
- The URLs Chorus hands out follow the form the client used. With pretty URLs on, Nextcloud
  generates `/apps/chorus/...`, but MCP clients compare the metadata's `resource` with the URL
  they connected to, so a client that came through `/index.php/` gets `/index.php/` URLs. A
  `resource` parameter in either form names the endpoint.
- Nextcloud caches app config for three seconds per web server, so `occ` switches OAuth within
  seconds; the admin page switches it at once.
- The endpoint's 401 now comes from Chorus. The body (`{"message": ...}`) and the login
  redirect for HTML clients stay as they were.
- Each OAuth client sees the user's tools with the user's grants. A token adds no permission of
  its own: the scope `mcp` stands for "this user's Chorus tools".
- Users cannot list or revoke their clients in the web interface yet. Admins can, with the occ
  command, and turning OAuth off stops every token at once.
- Clients that read the metadata strictly as OpenID Connect may miss OpenID-only fields
  (`jwks_uri`, `id_token_signing_alg_values_supported`). Chorus issues no ID tokens and does not
  claim to be an OpenID provider.

## Alternatives

- **Nextcloud's `oauth2` app.** Rejected: no PKCE or metadata, which MCP clients require, and
  its tokens open the whole account.
- **The OpenID Connect provider app with `user_oidc`.** Rejected: two more apps for every
  install, dynamic registration off by default (with registered clients reported to expire
  after about an hour), and tokens not bound to Chorus.
- **Issue Nextcloud app tokens from Chorus's flow.** Rejected: they are valid everywhere in
  Nextcloud, which breaks the audience requirement.
- **Client ID Metadata Documents now.** Deferred: Chorus would fetch URLs the client chooses,
  which needs guards against requests to internal hosts. Dynamic registration covers current
  clients.
- **Metadata at the root `/.well-known/oauth-authorization-server`.** Rejected: that URL names
  the whole host as the issuer, and some web servers do not route it to Nextcloud.
