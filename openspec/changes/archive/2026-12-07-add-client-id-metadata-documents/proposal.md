# Proposal

- A client may use an `https` URL as its `client_id`: Chorus fetches that Client ID Metadata Document at authorization, checks it, and needs no registration.
- A new admin switch, `oauth_registration_enabled` (on by default), turns dynamic client registration off.
- The metadata advertises `client_id_metadata_document_supported`; the consent page names the `client_id` host.

## Why

The MCP authorization spec says servers SHOULD support Client ID Metadata Documents and MAY support dynamic registration. Open registration lets anyone add clients (audit I2). With documents, an admin can close it.

## Non-goals

- Confidential clients, `private_key_jwt`, `logo_uri`.
- Pre-registered clients.
- Turning registration off by default.

## Impact

Existing clients are unaffected. No database migration. The endpoint and the token flow are unchanged.
