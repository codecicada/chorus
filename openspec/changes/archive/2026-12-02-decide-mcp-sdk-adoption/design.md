# Design

## Context

`lib/Mcp/McpServer.php` is the seam: a stateless handler of about 140 lines for `initialize`,
`ping`, `tools/list` and `tools/call`, behind `McpController`, which Nextcloud authenticates.
Its comment says an OpenSpec change will decide whether Chorus moves to the official PHP SDK
(`mcp/sdk`) before it adds resources, prompts or server-to-client streams. The archived design of
`adopt-openspec-for-contract` also left open whether providers publish MCP resources (for
example `nc://notes/{id}`) or only tools.

What `mcp/sdk` is at v0.10.0 (2026-11-10), read from its source and Packagist:

- Maintained by the PHP Foundation and Symfony. It is experimental until its first major
  release; 0.10.0 alone renames most namespaces and breaks several behaviours. There have been
  14 releases in a year.
- It serves protocol versions `2024-11-05` to `2025-11-25` through `initialize`, and the
  stateless revision `2026-07-28`, which drops the handshake and sessions. Over HTTP it runs
  without sessions unless one is configured, so it can run inside a Nextcloud controller. It
  needs a PSR-7 request, which can be built from `IRequest` with the `guzzlehttp/psr7` that
  Nextcloud ships.
- It requires PHP 8.2, as Chorus does. Of its 22 dependencies, Nextcloud 34 ships 10 (the PSR
  interfaces, `symfony/uid`, `symfony/deprecation-contracts`, `doctrine/deprecations`). The other
  11 would ship inside Chorus: `opis/json-schema` (with `opis/string` and `opis/uri`),
  `php-http/discovery`, `phpdocumentor/reflection-docblock` (with `reflection-common` and
  `type-resolver`), `phpstan/phpdoc-parser`, `psr/http-server-handler`,
  `psr/http-server-middleware` and `webmozart/assert`. Chorus has no runtime dependency today.
- It checks tool arguments with full JSON Schema and answers a mismatch with `-32602`. Chorus
  checks a specified subset and returns a tool error, as `provider-contract` requires.

## Decision

1. **Chorus keeps its own handler.** No specified behaviour needs the SDK. Moving would add 11
   bundled libraries, which Nextcloud apps share one autoloader with, and an API that still
   breaks between minor versions. It would also change error forms that the specs fix.
2. **Providers publish tools only.** The provider contract offers no resources and no prompts. A
   provider that wants to expose an object, such as a note, does so through a read tool. In MCP
   the model calls tools, while the client application or the user picks resources and prompts;
   none of the bundled providers needs the latter.
3. **Protocol `2026-07-28` is not served.** A client that sends `initialize` with it gets
   `2025-11-25`, as for any unknown version. A request without `initialize` that names it in
   `MCP-Protocol-Version` already gets 400. Serving it is a change of its own.
4. **Revisit** when `mcp/sdk` reaches 1.0, or when a requirement needs what the handler lacks:
   resources, prompts, requests from the server to the client, notifications, or the stateless
   revision.

## Consequences

- No code changes except the comment in `McpServer.php`. The contract version stays 0.5.0: the
  new requirement describes what the contract already is.
- The `provider-contract` requirement "Providers publish tools only" and the `mcp-endpoint`
  scenario for `2026-07-28` record the decision where provider authors read.
- Chorus keeps maintaining the protocol code itself. That code is small, and `scripts/smoke.sh`
  covers it.

## Alternatives

- **Move to `mcp/sdk` now.** Rejected for the reasons in decision 1.
- **Resources only for providers that ask for them.** Deferred: it needs the
  `resources/list` and `resources/read` methods, a URI scheme, and grants for reads outside tools.
  No provider asks for it yet.
- **A resource for each tool result.** Rejected: tool results already carry the data, and
  clients would see every result twice.
