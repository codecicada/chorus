# Chorus for Nextcloud

Chorus turns your Nextcloud into an MCP server. Claude, ChatGPT and other
[Model Context Protocol](https://modelcontextprotocol.io) clients can then read and change your
data in Nextcloud apps, as you and with your permissions.

**Status: early development.** Do not install it on a production instance yet.

## Why Chorus

- **Native.** Chorus is a Nextcloud app. It needs no extra container, no Python and no separate
  sign-in. Your Nextcloud is the MCP server.
- **Each app owns its tools.** A Nextcloud app registers its own tools through a small, versioned
  [provider contract](openspec/specs/provider-contract/spec.md). The team that maintains Deck maintains
  the Deck tools, next to the code they call.
- **Community-run.** No company owns Chorus and no paid product sits on top of it. Decisions follow
  [GOVERNANCE.md](GOVERNANCE.md).

## How it works

```
MCP client ──HTTP──▶ /index.php/apps/chorus/mcp
                        │  Nextcloud signs the user in (app password)
                        ▼
                   Chorus: protocol, tool list, checks
                        │  RegisterToolProvidersEvent
          ┌─────────────┼──────────────┐
          ▼             ▼              ▼
   Files provider   Deck provider   Notes provider ...
   (in Chorus)      (in Deck)       (in Notes)
```

Tools are named `<app>_<tool>`, for example `files_read` or `deck_create_card`. Every tool runs as
the signed-in user, so the app's normal permission checks apply.

## Try it

You need Docker.

```bash
docker compose up -d
./scripts/smoke.sh
```

Then point your MCP client at `http://localhost:8080/index.php/apps/chorus/mcp` with HTTP Basic
auth. Use `admin` and an app password from *Settings → Security*.

## Tools today

| App | Tools | Where the code lives |
|---|---|---|
| Files | `files_list`, `files_read`, `files_write`, `files_create_folder`, `files_delete` | [lib/Providers/Files](lib/Providers/Files) |

## Add tools for your app

Read [Writing a provider](docs/writing-a-provider.md). In short: implement `IToolProvider` and
register it from a listener for `RegisterToolProvidersEvent`. Your app does not need Chorus to be
installed. Until your app ships its provider, it can live in this repository under
`lib/Providers/<App>/`, with its own maintainer.

## Roadmap

1. Provider contract 0.1 and the Files provider. **(this scaffold)**
2. Per-user grants: an admin sets read, write and delete rights per user and per app.
3. Incubated providers with full create, read, update and delete: Notes, Calendar, Contacts, Deck,
   Tasks.
4. OAuth 2.1 sign-in for MCP clients, next to app passwords.
5. Input validation against the full JSON Schema of each tool.
6. First release in the Nextcloud app store, once there are two maintainers.

## Get involved

- Read [CONTRIBUTING.md](CONTRIBUTING.md) and [GOVERNANCE.md](GOVERNANCE.md).
- Pick an app you use and help write its provider.
- Report security problems as described in [SECURITY.md](SECURITY.md), not in a public issue.

## License

[AGPL-3.0-or-later](LICENSE).
