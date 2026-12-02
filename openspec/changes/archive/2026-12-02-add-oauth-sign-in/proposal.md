# Proposal

- Clients that accept only OAuth can sign in: Chorus is its own OAuth 2.1 server, with PKCE,
  dynamic registration and consent after the Nextcloud login.
- Chorus tokens work only at the MCP endpoint, not as Nextcloud credentials.
- Off until an admin turns it on. App passwords keep working.

## Why

App passwords sit in client configs. Nextcloud's `oauth2` app lacks PKCE and metadata, and its
tokens open the whole account.

## What Changes

- `lib/OAuth/`, three tables, Bearer sign-in at the endpoint, an admin switch, smoke.

## Non-goals

- No Client ID Metadata Documents, no scopes beyond `mcp`, no page for users to revoke
  clients, no introspection or revocation endpoint.

## Capabilities

### New Capabilities

- `oauth`: metadata, registration, authorization, tokens, lifecycle.

### Modified Capabilities

- `mcp-endpoint`: Chorus signs the user in.

## Impact

`lib/OAuth/`, `McpController`, a migration, admin page, occ, smoke, docs.
