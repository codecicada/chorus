<p align="center">
  <img src=".github/readme-logo.svg" alt="Chorus logo" width="96" height="96">
</p>

<h1 align="center">Chorus for Nextcloud</h1>

<p align="center">
  <a href="https://github.com/codecicada/chorus/actions/workflows/ci.yml"><img src="https://github.com/codecicada/chorus/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://apps.nextcloud.com/apps/chorus"><img src="https://img.shields.io/badge/App%20Store-chorus-0082c9?logo=nextcloud&logoColor=white" alt="Nextcloud App Store"></a>
  <img src="https://img.shields.io/badge/Nextcloud-34%E2%80%9335-0082c9?logo=nextcloud&logoColor=white" alt="Nextcloud 34–35">
  <img src="https://img.shields.io/badge/PHP-%E2%89%A5%208.2-777bb4?logo=php&logoColor=white" alt="PHP ≥ 8.2">
</p>

Chorus turns your Nextcloud into an MCP server. Claude, ChatGPT and other
[Model Context Protocol](https://modelcontextprotocol.io) clients can then read and change your
data in Nextcloud apps, as you and with your permissions.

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
                        │  sign-in: app password, or a Chorus OAuth token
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

## Install

Chorus is on the [Nextcloud App Store](https://apps.nextcloud.com/apps/chorus). It needs
Nextcloud 34 or 35 and PHP 8.2 or later.

1. As an admin, open **Apps** in Nextcloud, search for **Chorus** (categories *AI*,
   *Integration* and *Tools*) and click **Download and enable**. Or run
   `occ app:install chorus`.
2. Decide who gets which tools before users connect: every user starts with read-only tools on
   every app. See [Grants](#grants) and [Open Chorus to more users](#open-chorus-to-more-users).
3. Point your MCP client at `https://<your-nextcloud>/index.php/apps/chorus/mcp`. Sign in with
   an app password from *Settings → Security* (HTTP Basic), or turn on
   [OAuth sign-in](#oauth-sign-in) for clients that accept only OAuth.

Nextcloud then offers updates on the Apps page like any other app. Each release is also attached
to its [GitHub release](https://github.com/codecicada/chorus/releases) as `chorus-X.Y.Z.tar.gz`,
code-signed: unpack it into `custom_apps/` as `chorus/` and run `occ app:enable chorus` (or
`occ upgrade` for an update). [RELEASING.md](RELEASING.md) covers how releases are made.

## Try it locally

You need Docker.

```bash
docker compose up -d
./scripts/smoke.sh
```

Then point your MCP client at `http://localhost:8080/index.php/apps/chorus/mcp` with HTTP Basic
auth. Use `admin` and an app password from *Settings → Security*. A client that accepts only
OAuth needs [OAuth sign-in](#oauth-sign-in) turned on. Every request must carry an
`Authorization` header, Basic with an app password or a Bearer token: the endpoint refuses a
Nextcloud browser session on its own, so a web page cannot call it with the user's cookie.

## OAuth sign-in

MCP clients that accept only OAuth can sign in without an app password. Chorus is its own OAuth
2.1 authorization server, as the MCP authorization specification describes: the client finds it
from the endpoint's 401, registers itself, and opens a Nextcloud page where the user signs in and
approves the client. The client gets tokens that work only at the Chorus endpoint, not anywhere
else in Nextcloud: access tokens last an hour, refresh tokens 30 days.

OAuth is off until an admin turns it on, at *Administration settings → Chorus* or with occ:

```bash
occ config:app:set chorus oauth_enabled --value=true --type=boolean
```

Then give the client the endpoint URL and nothing else. App passwords keep working. Each user
approves each client and picks the most it may do: `read` (preselected), `write` or `delete`. The
client gets the user's tools up to the lower of that level and the user's [grant](#grants) on each
app, so a level never adds access. Users see the clients they approved at
*Personal settings → Chorus*, and can change a client's level or revoke it there, after confirming
their password. Listing, approving, changing and revoking need the user's own sign-in: a program
signed in with an app password, or any request with a Bearer token, is refused. Clients approved before Chorus
had levels have no limit of their own until the user sets one. A password change or reset, and
disabling the user, end every token of that user. To end them by hand, run
`occ chorus:oauth:revoke <user>`; turning OAuth off stops all of them at once. Nextcloud's own
`oauth2` app is not used: it has no PKCE or discovery, and its tokens open the whole account.

A client can also name itself by the `https` URL of a
[Client ID Metadata Document](https://datatracker.ietf.org/doc/draft-ietf-oauth-client-id-metadata-document/)
instead of registering. Chorus fetches that document when the user opens the approval page, and
the page shows the host that serves it. Registration is open to any client while it is on, which
is the default. An admin who wants only metadata-document clients turns it off on the same admin
page or with occ; clients that registered before keep working:

```bash
occ config:app:set chorus oauth_registration_enabled --value=false --type=boolean
```

## App password limits

A client that signs in with an app password has the user's full [grants](#grants) until the user
limits it. After its first request it shows at *Personal settings → Chorus*, with its last use, and
the user can set the most it may do there: `read`, `write` or `delete`, after confirming their
password. The limit holds for HTTP Basic and Bearer alike and survives a rotation of the app
password, and the client cannot change it: Chorus refuses to list or change these clients for a
request signed in with an app password or a Bearer token.

The limit covers Chorus only. The same app password still opens WebDAV and Nextcloud's other APIs,
where a client can write and delete files whatever its level in Chorus. For a client that must not,
use [OAuth sign-in](#oauth-sign-in): its tokens work nowhere else. Revoke an app password under
*Settings → Security*.

## Grants

Every user starts with the fallback grant, `read`, on every app: only read-only tools are listed.
An admin grants more, per app, under **Settings → Administration → Chorus**, or with `occ`:

```bash
occ chorus:grant:set files write --group=staff   # a group: the highest of a user's groups counts
occ chorus:grant:set files delete --user=alice   # a user: overrides the user's groups
occ chorus:grant:set files read --default        # the app's default for everyone else
occ chorus:grant:remove files --user=alice
occ chorus:grant:list [files] [--output=json]
occ chorus:grant:fallback [none|read]            # apps without any grant: print or set
```

Levels are `none`, `read`, `write` and `delete`, and each includes the ones below it. A tool needs
`read` if it is read-only, `delete` if it is destructive (`files_write` can overwrite, so it needs
`delete`), and `write` otherwise.

The settings page uses an admin-only OCS API. It takes the same target options as `occ` and
refuses the same input with the same messages. Changes through it (set, remove, the fallback
grant and the OAuth switch) need a password confirmation in the last 30 minutes, which the page
asks for. An app password never counts as one, not even where Nextcloud skips the confirmation (some
sign-in backends, or `allowed_no_password_confirmation_ranges`): a script signed in with an app
password can list grants, and gets 403 `Password confirmation is required` on changes. Nextcloud's
own app config API can still set the switches and the fallback grant there. Scripts change grants
with `occ`. Send `OCS-APIRequest: true`:

```bash
API=https://cloud.example.com/ocs/v2.php/apps/chorus/api/v1/grants
curl -u admin:APP_PASSWORD -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$API?app=files"
```

The fallback grant has its own route, `/api/v1/fallback`: `GET` returns `{"level": ...}`, and
`POST` with `level=none` or `level=read` sets it.

## Tool call log

Every user sees what their MCP clients did under *Personal settings → Chorus*: the time, the client,
the tool, what the call was about and how it ended. Read calls are listed too, since reading is how
data leaves. A call is logged before its tool runs, so one that is still running, or never ended, is
listed as *Not finished*.

- **What is kept.** The tool's name, and the few arguments that say what a call was about, such as
  a path or an id. Never content, titles, search terms, messages, results or error texts.
- **For how long.** 30 days. For each client of a user, at most the newest 10,000 calls that could
  change something, 10,000 reads and 1,000 rejected calls, such as calls without the grant for them.
  Background jobs delete the rest. Deleting a user deletes their entries.
- **Who can read it.** Only the user, in a browser session or with the login password. A client that
  signs in with an app password or any other token gets 403, and a Chorus OAuth token does not work
  outside the MCP endpoint, so one client cannot read what another did. Nobody can delete single entries.

Calls to tools that change or delete something also go to Nextcloud's audit log (the
*Auditing / Logging* app, once an admin enables it and has it log at level info), with the user, the
client, the tool and the outcome, but without the target.

## Open Chorus to more users

Nextcloud's app enablement decides who reaches Chorus. Users outside it get HTTP 412 at the
endpoint, whatever their credential. To open Chorus to everyone without opening every app to
them:

1. Set the fallback grant to `none`: `occ chorus:grant:fallback none`, or the select on the
   settings page. Apps without a grant then show no tools, including apps a later Chorus release
   adds.
2. Grant what each group needs, for example `occ chorus:grant:set notes write --group=staff`.
3. Enable Chorus for everyone (`occ app:enable chorus`) or for more groups
   (`occ app:enable chorus --groups staff --groups ops`).

Every tool acts as the signed-in user, with Nextcloud's own permission checks, so a grant never
reaches beyond what the user can do in Nextcloud. The security model is written down in
[openspec/specs/security-model](openspec/specs/security-model/spec.md).

## Tools today

| App | Tools | Where the code lives |
|---|---|---|
| Files | `files_list`, `files_read`, `files_read_document`, `files_view_image`, `files_write`, `files_create_folder`, `files_delete`, `files_move`, `files_copy`, `files_search` | [lib/Providers/Files](lib/Providers/Files) |
| Deleted files (app id `files_trashbin`) | `files_trashbin_list`, `files_trashbin_restore` | [lib/Providers/Trash](lib/Providers/Trash) |
| Versions (app id `files_versions`) | `files_versions_list`, `files_versions_restore` | [lib/Providers/Versions](lib/Providers/Versions) |
| Calendar (events and tasks; needs the Calendar app) | `calendar_list_calendars`, `calendar_list_events`, `calendar_create_event`, `calendar_update_event`, `calendar_delete_event`, `calendar_list_tasks`, `calendar_create_task`, `calendar_update_task`, `calendar_delete_task` | [lib/Providers/Calendar](lib/Providers/Calendar) |
| Contacts (needs the Contacts app) | `contacts_list_address_books`, `contacts_search`, `contacts_create_contact`, `contacts_update_contact`, `contacts_delete_contact` | [lib/Providers/Contacts](lib/Providers/Contacts) |
| Notes (needs the Notes app) | `notes_list`, `notes_read`, `notes_create`, `notes_update`, `notes_delete` | [lib/Providers/Notes](lib/Providers/Notes) |
| Deck (needs the Deck app) | `deck_list_boards`, `deck_list_cards`, `deck_create_card`, `deck_update_card`, `deck_move_card`, `deck_delete_card`, `deck_list_comments`, `deck_add_comment`, `deck_update_comment`, `deck_delete_comment`, `deck_assign_user`, `deck_unassign_user`, `deck_create_stack`, `deck_update_stack`, `deck_move_stack`, `deck_delete_stack` | [lib/Providers/Deck](lib/Providers/Deck) |
| Talk (app id `spreed`; needs the Talk app) | `spreed_list_conversations`, `spreed_list_messages`, `spreed_send_message`, `spreed_mark_as_read`, `spreed_edit_message`, `spreed_delete_message`, `spreed_add_reaction`, `spreed_remove_reaction`, `spreed_create_conversation` | [lib/Providers/Talk](lib/Providers/Talk) |
| News (needs the News app) | `news_list_feeds`, `news_list_items`, `news_read_item`, `news_mark_read`, `news_mark_all_read`, `news_mark_unread`, `news_set_starred`, `news_add_feed`, `news_rename_feed`, `news_move_feed`, `news_delete_feed`, `news_get_feed_filter`, `news_set_feed_filter`, `news_create_folder`, `news_rename_folder`, `news_delete_folder` | [lib/Providers/News](lib/Providers/News) |
| Whiteboard (needs the Whiteboard app) | `whiteboard_list`, `whiteboard_read`, `whiteboard_create`, `whiteboard_add_elements` | [lib/Providers/Whiteboard](lib/Providers/Whiteboard) |
| Collectives (needs the Collectives app) | `collectives_list_collectives`, `collectives_list_pages`, `collectives_read_page`, `collectives_create_page`, `collectives_update_page` | [lib/Providers/Collectives](lib/Providers/Collectives) |
| Tables (needs the Tables app) | `tables_list_tables`, `tables_list_columns`, `tables_list_rows`, `tables_create_row`, `tables_update_row`, `tables_delete_row` | [lib/Providers/Tables](lib/Providers/Tables) |
| Shares (app id `files_sharing`) | `files_sharing_list_shares`, `files_sharing_share`, `files_sharing_update_share`, `files_sharing_unshare` | [lib/Providers/Shares](lib/Providers/Shares) |
| Tags (app id `systemtags`) | `systemtags_list_tags`, `systemtags_tag`, `systemtags_untag` | [lib/Providers/SystemTags](lib/Providers/SystemTags) |
| Search (app id `chorus`): one search over files, tags, events, tasks, contacts, notes, Deck, Talk, News and Collectives, in the apps the user has and may read | `chorus_search` | [lib/Providers/Search](lib/Providers/Search) |

## Add tools for your app

Read [Writing a provider](docs/writing-a-provider.md). In short: implement `IToolProvider` and
register it from a listener for `RegisterToolProvidersEvent`. Your app does not need Chorus to be
installed. Until your app ships its provider, it can live in this repository under
`lib/Providers/<App>/`, with its own maintainer.

## Roadmap

1. Provider contract 0.1 and the Files provider. **(done)**
2. Per-user grants: an admin sets read, write and delete rights per user and per app. **(done:
   settings page and `occ`)**
3. Incubated providers with full create, read, update and delete: Calendar and Tasks, Contacts,
   Notes and Deck. **(done)**
4. OAuth 2.1 sign-in for MCP clients, next to app passwords. **(done: off until an admin turns
   it on)**
5. Input validation against the JSON Schema of each tool. **(done: the common keywords; see the
   provider guide)**
6. Releases in the Nextcloud app store, code-signed and published from GitHub releases. **(done:
   [apps.nextcloud.com/apps/chorus](https://apps.nextcloud.com/apps/chorus))**

## Get involved

- Read [CONTRIBUTING.md](CONTRIBUTING.md) and [GOVERNANCE.md](GOVERNANCE.md).
- Pick an app you use and help write its provider.
- Report security problems as described in [SECURITY.md](SECURITY.md), not in a public issue.

## License

[AGPL-3.0-or-later](LICENSE).
