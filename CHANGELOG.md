# Changelog

All notable changes to Chorus. The format follows [Keep a Changelog](https://keepachangelog.com),
and versions follow [semantic versioning](https://semver.org).

## Unreleased

## 0.28.1 - 2026-12-29

### Fixed

- Talk: `spreed_list_messages` lists voice messages, call recordings and private replies. It left them out without saying so.

## 0.28.0 - 2026-12-28

### Changed

- An error text from a tool is followed by a notice that it may hold text written by other people, as results already are.
- Only you can read the lists of your MCP clients (`GET /api/v1/oauth/clients` and `GET /api/v1/app-clients`). A request signed in with an app password or a token gets 403.

## 0.27.0 - 2026-12-28

### Changed

- The tool call log stores each call before its tool runs. A call that has not ended is listed as "Not finished", with the outcome `started`.

## 0.26.0 - 2026-12-28

### Changed

- The tool call log keeps its newest entries per client instead of per user: 10,000 changes, 10,000 reads and 1,000 rejected calls. A busy client no longer shortens the history of the others.

## 0.25.3 - 2026-12-27

### Changed

- `files_delete` and `notes_delete` refuse an item inside a share with download disabled, as `files_move` and `files_copy` do. Leaving the share still works.

## 0.25.2 - 2026-12-27

### Changed

- `files_read_document` is faster on documents with many parts or many attributes.

## 0.25.1 - 2026-12-27

### Changed

- New logo: three voices whose heights form a sound wave. The app icon and the README now share it.

### Fixed

- OAuth: Chorus stops reading a client's metadata document at the 5120-byte limit.

## 0.25.0 - 2026-12-26

Provider contract 0.9.0, additive: it adds `ToolDefinition::$loggedArguments` and changes nothing else.

### Added

- App passwords: a user can limit a client that signs in with an app password to `read`, `write` or
  `delete` at *Personal settings → Chorus*, as for OAuth clients. A client is listed once it signed in
  to Chorus; app passwords in use, and new ones, start without a limit. The limit covers Chorus only:
  the same app password still works on WebDAV and Nextcloud's other APIs.
- Tool call log: *Personal settings → Chorus* shows each user what their MCP clients did: time,
  client, tool, target and outcome. Chorus keeps ids and paths, never content, titles, search terms,
  messages or results. Entries go after 30 days, and at most the newest 10,000 per user stay. Clients
  signed in with an app password or OAuth cannot read the log. Write and delete calls also go to
  Nextcloud's audit log, without the target. Provider contract 0.9.0, additive: `ToolDefinition` gains
  `loggedArguments`, the arguments a provider lets the log keep.

### Security

- Only the user's own sign-in can approve an MCP client or change settings through Chorus. A program
  signed in with an app password could open the OAuth consent page and approve a client itself, and
  could change settings where Nextcloud skips its password confirmation. It now gets an error page,
  and 403 from the settings APIs. Requests with any other Bearer token, such as a one-time QR login
  token, are refused the same way. Reading still works.

## 0.24.0 - 2026-12-23

Provider contract 0.8.0, additive: it adds `ToolResult::image()` and changes nothing else.

### Added

- OAuth: a user picks the most a client may do, `read` (preselected), `write` or `delete`, when
  approving it, and can change it later at *Personal settings → Chorus*. The client gets the lower
  of that level and the user's grant. Clients approved before keep working without a limit. A browser
  session sent next to a Chorus token no longer stands in for a token that has ended.
- Deleted files: `files_trashbin_list` lists the user's trash and `files_trashbin_restore` restores
  an item from it. A restore needs the `write` grant, never overwrites a file, and returns the path
  where the item landed. No tool empties the trash or deletes from it. The trash has its own grants
  under `files_trashbin`: where `files` is set to `none`, set `files_trashbin` to `none` too, or its
  file names show with the default `read`.
- Versions (app id `files_versions`): `files_versions_list` lists the versions Nextcloud keeps of a
  file and `files_versions_restore` brings one back, so a client can undo a `files_write`. Restoring
  needs the `delete` grant: it replaces the file's content, which Nextcloud keeps as a version until
  it expires. Versions have their own grants under `files_versions`: where `files` is set to `none`,
  set `files_versions` to `none` too, or the dates, sizes, authors and labels of a file's versions
  show with the default `read`.
- Tables: a new provider for the Tables app, with `tables_list_tables`, `tables_list_columns`,
  `tables_list_rows`, `tables_create_row` (needs `write`), `tables_update_row` and
  `tables_delete_row` (both need `delete`). It works on tables and on views, so also for a user who
  has only a view shared with them. Written against Tables 2.5.0.
- Files: `files_move` and `files_copy` move, rename and copy files and folders of any type. They
  never replace an existing file, and refuse a source that a share gives without download. Both
  need the `delete` grant.
- Files: `files_read_document` reads the text of a DOCX, XLSX, PPTX, ODT, ODS or ODP document of at
  most 20 MiB, in parts of 100,000 characters. It needs the `read` grant. It refuses documents that
  unpack to too much, have a DOCTYPE, are damaged or have a password, and leaves out headers,
  footers, footnotes, speaker notes and comments.
- Files: `files_view_image` shows an image to the model, scaled by Nextcloud's previews to at most
  1568 pixels and 1 MiB. Provider contract 0.8.0, additive: `ToolResult::image()` returns an image.
- Search: `chorus_search` looks in every app at once (files, tags, calendar, contacts, notes, Deck,
  Talk, News and Collectives) and groups the hits by app, with the ids other tools take. It
  searches only the apps the user has enabled and holds at least `read` on.

## 0.23.0 - 2026-12-20

### Added

- Deck: every card the Deck tools return carries `created`, `lastModified` and `doneAt` (`null`
  until done), in the user's time zone like `duedate`, so a client can tell a card's age. Deck
  also updates `lastModified` when it reorders a stack's cards, so age a card by `doneAt` or
  `created`. `done` stays a boolean.

## 0.22.0 - 2026-12-15

### Added

- News: `news_get_feed_filter` and `news_set_feed_filter` read and set a feed's keyword filter,
  which marks read the items whose title, body or address holds a keyword. Setting one needs the
  `delete` grant, as it marks matching unread items read.

## 0.21.0 - 2026-12-13

### Added

- Deck: `deck_create_stack`, `deck_update_stack`, `deck_move_stack` and `deck_delete_stack` add,
  rename, reorder and delete a board's stacks (columns), through Deck's own stack service.

## 0.20.3 - 2026-12-10

### Changed

- The app store summary leads with what Chorus is: a native MCP server for Nextcloud, with no
  extra container, that Claude, ChatGPT and other AI agents use to reach your apps.
- The README has a logo and installs Chorus from the App Store.

## 0.20.2 - 2026-12-10

### Changed

- The app store lists Chorus under AI as well as Integration and Tools.
- A longer app store description: the tools per app, grants, sign-in and the provider contract.

## 0.20.1 - 2026-12-10

### Changed

- Releases are published as GitHub releases and on the Nextcloud App Store, with a code-signed
  package. [RELEASING.md](RELEASING.md) describes the steps. The app description no longer calls
  Chorus early development.

## 0.20.0 - 2026-12-08

### Added

- Talk reactions: `spreed_add_reaction` and `spreed_remove_reaction` react to a chat message with
  one emoji, or take the user's own reaction back, with Talk's react permission, read-only and
  lobby rules. Every returned message gains `reactions` (emoji to count) and `myReactions`.
- `spreed_create_conversation` starts a Talk group conversation with a name and other users, or
  opens the user's one-to-one conversation with one user. Talk's rules apply: who may start
  conversations, the admin's defaults and forced settings, and the sharing rules for one-to-one
  conversations. An unknown participant refuses the call before anything is created.
- OAuth clients can name themselves by the `https` URL of a Client ID Metadata Document instead
  of registering. Chorus fetches the document when the user opens the approval page (no
  redirects, no local addresses, at most 5120 bytes, 60 fetches per user per hour), and the page
  shows the host that serves it and whether the client returns to the user's own computer. The
  authorization server metadata advertises `client_id_metadata_document_supported`.

### Security

- An admin can turn open client registration off, on the admin page, through the OAuth settings
  API (`registration`) or with `occ config:app:set chorus oauth_registration_enabled`. While it
  is off, `/oauth/register` is 404 and the metadata has no `registration_endpoint`; clients that
  registered before keep working. Registration stays on by default.
- Whiteboard element `id`, `from` and `to` accept at most 255 characters, like the 4096 limit on
  element `text`. A longer value is a tool error and the board is unchanged.

## 0.19.0 - 2026-12-07

### Security

- Text that other people wrote is marked in tool results: Talk messages, Deck cards and comments,
  feed items, calendar events, shared files, notes, pages, whiteboards, contacts and tags. Each
  such tool names its fields in its description, in `_meta` `chorus/untrusted` and in a second
  text block after each successful result, and the server instructions say to treat that text as
  data. `structuredContent` is unchanged.
- `openWorldHint` is true for tools that reach outside the instance or deliver to other people:
  `news_add_feed`, the calendar updates and deletes (scheduling mail), the Talk message writes,
  `files_sharing_share` and `update_share`, Deck comment writes and `deck_assign_user`, and the
  Collectives page writes. The calendar descriptions mention the mail.
- The MCP endpoint refuses a request without an `Authorization` header, even when a Nextcloud
  browser session signed the user in: the endpoint has no CSRF check, so a web page could
  otherwise use the user's session cookie. HTTP Basic with an app password and Bearer tokens work
  as before; single sign-on set up in the web server without an `Authorization` header (such as
  `REMOTE_USER` or Kerberos) no longer reaches the endpoint, so use an app password or a token.
- The MCP endpoint reads at most 8 MiB of a request body. A larger body gets HTTP 413 with the
  JSON-RPC error `-32600` `Request too large`, before it is parsed.
- Long text inputs are bounded in the tool schemas: `files_write` and Notes `content` at
  1048576 characters, Notes `title` and `category` at 255, Whiteboard element `text` at 4096.
  Longer values are tool errors.
- Setting or removing a grant, setting the fallback grant and switching OAuth through the admin
  API need a password confirmation in the last 30 minutes (Nextcloud's non-strict password
  confirmation). The admin page asks for the password when the last confirmation is older. An app
  password never counts as a confirmation: scripts signed in with one get 403 `Password
  confirmation is required` on writes and change grants with occ instead. Reads and the occ
  commands are unchanged.
- A password change or reset, and disabling a user, end every Chorus OAuth code and token of the
  user, so re-enabling the user does not bring them back. The token endpoint answers
  `invalid_grant` for a disabled or deleted user and issues nothing; a refused refresh token
  of a disabled user also ends its grant.
- Users can revoke their own MCP clients. A new *Personal settings → Chorus* section lists the
  clients a user approved with OAuth, with a Revoke button each that asks for the password first.
  Behind it, `GET /ocs/v2.php/apps/chorus/api/v1/oauth/clients` lists the user's clients and
  `DELETE .../oauth/clients/{grantId}` revokes one; another user's grant id gets the same 404 as
  an unknown one.

### Changed

- Provider contract 0.7.0, breaking. `ToolDefinition` gains `openWorld` and `untrusted` (0.6.0),
  and missing hints now fail closed: `destructive` and `openWorld` default to `!readOnly`, as
  MCP's own annotation defaults do. A third-party write tool without hints now needs the
  `delete` grant and publishes `destructiveHint` and `openWorldHint` true. Provider authors: set
  `destructive` and `openWorld` explicitly on every write tool. Bundled tools state their hints
  and keep their grant levels and annotations.
- `deck_list_cards` lists at most 500 cards and cuts each description to 10,000 characters;
  stacks past the cap are listed with no cards. A new optional `stackId` lists one stack, to page
  through a large board. `news_read_item` cuts `body` to 200,000 characters. Both results gain
  `truncated`, true when something was cut; `items` keeps its shape.

## 0.18.0 - 2026-12-07

### Changed

- `files_sharing_share` and `files_sharing_update_share` are marked destructive and need the
  `delete` grant on `files_sharing`: a share hands data to another person, and many clients skip
  confirmation for tools that are not destructive. Raise a `write` grant to `delete` to keep
  them.
- `news_mark_read` takes `itemIds` only. The new `news_mark_all_read` marks a feed, a folder or
  everything read; it is destructive, since which items were unread is lost, and needs the
  `delete` grant on `news`. A `news_mark_read` call with `feedId`, `folderId` or `all` gives an
  error naming the new tool.
- `files_sharing_list_shares` says that a link's `url` opens it without signing in, and
  `news_add_feed` says it first purges feeds deleted more than 10 minutes ago, as News does.

## 0.17.4 - 2026-12-07

### Security

- User grants are stored under the user's own id. A user id typed with other letter case
  (`--user=Alice` for `alice`) was accepted, listed by `chorus:grant:list`, and never applied,
  so a grant meant to restrict a user did not. The upgrade rewrites such grants; where the exact
  id already had a grant for the same app, that one is kept and the other removed.

## 0.17.3 - 2026-12-06

### Security

- `files_read`, `whiteboard_read`, `whiteboard_add_elements`, `notes_read` and `notes_update`
  refuse the content of a share with download disabled when the admin has turned off view
  without download (`shareapi_allow_view_without_download`), as WebDAV does: `Not permitted:
  /<path>` for files and boards, `Not permitted: note <id>` for notes. Instances that keep the
  default setting see no change.

## 0.17.2 - 2026-12-06

### Security

- The MCP endpoint is rate-limited: 600 requests a minute per signed-in user, and 600 a minute
  per client address for requests that sign in with a Chorus access token or not at all. Over the
  limit, Nextcloud answers 429. Admins can change the limit with `ratelimit_overwrite`.
- `files_read`, `notes_read`, `collectives_read_page` and `whiteboard_read` enforce their size
  limits on the bytes they read, so a file whose cached size is out of date can no longer get
  past them.
- `news_add_feed` refuses an address whose host Nextcloud does not allow for remote requests,
  such as a local address, before it calls News.
- Calendar: an event or task `id` of `.`, `..` or with a `/` gives `Not found` before any CalDAV
  request, so it can never name the calendar or the calendar home.
- Deck: `deck_assign_user` and `deck_unassign_user` always go through Deck's edit check. A
  read-only board member got success for a user already in the asked state.

### Fixed

- Talk: `spreed_send_message` refuses a `replyTo` that Talk itself does not allow a reply to,
  such as a message by a deleted user, with `Not found: message <id>`.
- `calendar_list_tasks` reads open tasks page by page instead of all at once, up to 5000 per
  calendar.

### Changed

- Chorus logs at debug level when an app's own tool provider replaces the one Chorus bundles.

## 0.17.1 - 2026-12-05

### Security

- OAuth: a client's redirect URI is accepted only in a plain form that browsers and Chorus read
  the same way. A URI with a backslash or user info in its authority could make the consent
  page name a different host than the one the browser was sent to with the code
  ([GHSA-3w5r-hrmh-gvhm](https://github.com/codecicada/chorus/security/advisories/GHSA-3w5r-hrmh-gvhm)).
  Authorization requests check stored redirect URIs against the same rules.
- Shares: a reshare made or changed with `files_sharing_share` or `files_sharing_update_share`
  now keeps the "download disabled" and "hide download" restrictions of the share it comes from,
  as in Nextcloud's own sharing API
  ([GHSA-4w84-pxgq-m2j6](https://github.com/codecicada/chorus/security/advisories/GHSA-4w84-pxgq-m2j6)).

## 0.17.0 - 2026-12-05

### Added

- News: manage feeds and folders. `news_add_feed` subscribes to a feed by its address, optionally
  into a folder, loads its items and returns the feed, or says it already exists or that no feed
  was found. It, `news_rename_feed`, `news_move_feed` (into a folder or out of it),
  `news_create_folder` and `news_rename_folder` need `write`. `news_delete_feed` (with its items)
  and `news_delete_folder` (with its feeds and their items) are destructive and need `delete`.

## 0.16.0 - 2026-12-03

### Added

- Deck: `deck_assign_user` and `deck_unassign_user` assign a user to a card, or remove them, by
  card id and user id, through Deck's own checks and notifications. Both are idempotent. Every
  card result, and `deck_list_cards`, now carries `assignedUsers`, the assigned user ids.

## 0.15.3 - 2026-12-03

### Fixed

- Log messages about a provider name its app: a failing tool was logged as
  `Tool list_boards of app {app} failed`, because Nextcloud's logger keeps the context key `app`
  for itself. The key is now `appId`, and the log entries' app is `chorus`.

## 0.15.2 - 2026-12-03

### Fixed

- With an OAuth token, every Deck tool failed: Deck's services take their user from the
  session, which a token sign-in left empty. A token sign-in now sets the session's user for the
  request, as Nextcloud's own token login does, and removes it afterwards.

## 0.15.1 - 2026-12-03

### Fixed

- `appinfo/info.xml` follows the app store schema's element order (`namespace` after `author`,
  `category` before `bugs`), and CI checks it against the schema.

## 0.15.0 - 2026-12-02

### Added

- The fallback grant, for apps without any grant, is a setting: `read` as before, or `none`, so
  Chorus can be enabled for every user and opens no app until it is granted. Set it with
  `occ chorus:grant:fallback`, the admin API (`/api/v1/fallback`) or the settings page.
- A `security-model` spec: Nextcloud's app enablement decides who reaches Chorus, tools act as
  the user, credentials, and what opening Chorus to more users needs.

## 0.14.0 - 2026-12-02

### Added

- OAuth 2.1 sign-in for MCP clients, off until an admin turns it on (admin page, or
  `occ config:app:set chorus oauth_enabled --value=true --type=boolean`). Chorus is its own
  authorization server: dynamic client registration, PKCE (S256), a consent page after the
  Nextcloud login, and tokens that work only at the MCP endpoint. `occ chorus:oauth:revoke <user>`
  ends a user's tokens. App passwords keep working.

### Changed

- The MCP endpoint signs the user in itself, so that a Chorus OAuth token reaches it. Requests
  without credentials get the same 401 body and login redirect as before, plus an OAuth challenge
  while OAuth is on.
- Decided: Chorus keeps its own MCP handler and does not move to the official PHP SDK
  (`mcp/sdk`) while that SDK is experimental. Providers publish tools only, and the specs and
  the provider guide now say so. No behaviour changes.

## 0.13.0 - 2026-12-02

### Added

- `files_search` in the Files provider: find the user's files by name, type, modification date
  and tag, newest first, with a limit, in one database query as WebDAV SEARCH does.
- Tags provider, under the app id `systemtags`: `systemtags_list_tags`, `systemtags_tag` (with
  `create` for a missing tag, when Nextcloud allows it) and `systemtags_untag`, through the public
  tag manager, with the checks of Nextcloud's own tag interface.

## 0.12.0 - 2026-12-02

### Added

- Shares provider, under the app id `files_sharing`: `files_sharing_list_shares` (shares made by
  the user, of every type, or made with the user), `files_sharing_share` (a file or folder with a
  user or a group), `files_sharing_update_share` (permissions, expiration, note) and
  `files_sharing_unshare`, through the public share manager, so Nextcloud's sharing settings
  apply. Only a share's owner or maker may change or remove it. Public links are listed with
  their address but not created.

### Changed

- The grants page lists every grant in one compact table, grouped by app, instead of one
  full-width table per app. The form picks the app from a list, starts on Group, and its fields
  line up.

## 0.11.0 - 2026-12-02

### Added

- Collectives provider: `collectives_list_collectives`, `collectives_list_pages` (with a title
  filter), `collectives_read_page` (the page's Markdown and its ETag), `collectives_create_page`
  and `collectives_update_page` (replaces the content; needs the ETag of a read), through
  Collectives' own services, so membership and edit levels apply. A write made while someone has
  the page open is resolved by the Text editor.

## 0.10.0 - 2026-12-01

### Added

- Whiteboard provider: `whiteboard_list`, `whiteboard_read` (a board as a compact list of shapes,
  texts and arrows, labels folded into their shape), `whiteboard_create` and
  `whiteboard_add_elements` (rectangles, ellipses, diamonds, texts and bound arrows). Boards are
  read and written as files through the public files API. Writes need the ETag of a read and
  refuse a board saved in the last five minutes unless forced: a browser that has the board open
  would erase the new elements on its next save.

## 0.9.0 - 2026-12-01

### Added

- News provider: `news_list_feeds`, `news_list_items` (by feed, folder, unread or starred, newest
  first), `news_read_item` (the body as plain text), `news_mark_read` (by item, feed, folder or
  all, up to a newest item id), `news_mark_unread` and `news_set_starred`, through News's own
  services, which only reach the user's own feeds. No News tool needs `delete`.

## 0.8.0 - 2026-12-01

### Added

- Talk provider, under Talk's app id `spreed`: `spreed_list_conversations`,
  `spreed_list_messages`, `spreed_send_message` (with an optional `replyTo`),
  `spreed_mark_as_read`, `spreed_edit_message` and `spreed_delete_message`. It calls Talk's
  internal services and makes the checks Talk's own API makes: participants only, no writes in
  read-only conversations or without the chat permission, the lobby, and only the author or a
  moderator may change a message. Grant it on `spreed`. Federated conversations are not
  supported.

## 0.7.0 - 2026-12-01

### Added

- Deck provider: card comments with `deck_list_comments`, `deck_add_comment` (with an optional
  `replyTo`), `deck_update_comment` and `deck_delete_comment`, through Deck's own comment
  service, so its permissions apply and only a comment's author can edit or delete it.

### Changed

- Provider contract 0.5.0: `RegisterToolProvidersEvent` no longer has `registerBundled()`, and
  `getProviders()` returns app id to provider class, without a `bundled` flag. Apps only call
  `register()`, as before. Chorus's bundled providers are listed in
  `lib/Tools/BundledProviders.php` and added after the event, under the apps' own registrations.

## 0.6.1 - 2026-12-01

### Fixed

- Deck provider: a `duedate` without an offset (such as `2030-01-10`) is read in the user's time
  zone instead of UTC, so it no longer lands on the evening before west of UTC. Due dates come
  back with the user's offset.

## 0.6.0 - 2026-12-01

### Added

- Deck provider, bundled under the app id `deck` (listed for users with the Deck app enabled):
  `deck_list_boards`, `deck_list_cards`, `deck_create_card`, `deck_update_card`,
  `deck_move_card`, `deck_delete_card`. Boards and stacks are read-only; cards have a title,
  description, due date, done and archived. Deck has no public API, so the provider calls Deck's
  services (written against Deck 1.18.7, checked on 1.19.3) with Deck's own permissions.
- The dev stack and the package smoke test install the Deck app.

## 0.5.0 - 2026-12-01

### Added

- Notes provider, bundled under the app id `notes` (listed for users with the Notes app
  enabled): `notes_list`, `notes_read`, `notes_create`, `notes_update`, `notes_delete`. Title,
  Markdown content, category and favorite; a missing title comes from the content. Notes has no
  public API, so the provider calls the Notes app's `NotesService` (written against Notes 6.1.1).
  A deleted note goes to the Files trash bin.
- The dev stack and the package smoke test install the Notes app.

## 0.4.0 - 2026-12-01

### Added

- Contacts provider, bundled under the app id `contacts` (listed for users with the Contacts app
  enabled): `contacts_list_address_books`, `contacts_search`, `contacts_create_contact`,
  `contacts_update_contact`, `contacts_delete_contact`. Plain fields (name, emails, phones,
  organization, title, note, birthday); other vCard properties are kept on update. Chorus checks
  the address book's permissions before each write. Deletes are permanent: contacts have no trash
  bin. The system address book (every user of the instance) is not listed.
- The dev stack and the package smoke test install the Contacts app.

## 0.3.0 - 2026-12-01

### Added

- Calendar provider, bundled under the app id `calendar` (listed for users with the Calendar app
  enabled): `calendar_list_calendars`, `calendar_list_events`, `calendar_create_event`,
  `calendar_update_event`, `calendar_delete_event`, and the same for tasks (VTODO). Plain fields
  and ISO 8601 times; no attendees, so no invitations are sent. Updates and deletes go through
  Nextcloud's CalDAV server as the user, so calendar permissions and the trash bin apply. A
  user with no grant on `calendar` can list but not create, change or delete.
- The dev stack and the package smoke test install the Calendar app.

## 0.2.0 - 2026-12-01

### Added

- Grants: an admin sets `none`, `read`, `write` or `delete` per app for a user, a group or as the
  app's default, with `occ chorus:grant:set`, `chorus:grant:remove` and `chorus:grant:list`.
  Grants of a deleted user or group are removed. New table `chorus_grants`.
- Grants settings page under Settings → Administration → Chorus, and the admin-only OCS API
  behind it at `/ocs/v2.php/apps/chorus/api/v1/grants` (list, set, remove). It refuses the same
  input as `occ`, with the same messages.

### Changed

- Provider contract 0.3.0: a tool's hints now decide who may use it. `readOnly` tools need the
  grant `read`, `destructive` tools `delete`, others `write`. With no grant a user has `read`, so
  write and delete tools are hidden, and refused as unknown, until an admin grants more.
- Provider contract 0.4.0: Chorus validates call arguments against the tool's input schema
  (`type`, `required`, `properties`, `additionalProperties`, `items`, `enum`, string length,
  number range and item count) before the provider runs, and returns the first violation as a
  tool error, such as `text must be a string`. A `null` required argument no longer passes when
  the schema gives a type. A tool whose schema gives one of these keywords the wrong shape is
  dropped with a warning.

## 0.1.0 - 2026-11-29

### Added

- MCP endpoint at `/index.php/apps/chorus/mcp` (Streamable HTTP, JSON responses):
  `initialize`, `ping`, `tools/list`, `tools/call`.
- Provider contract 0.1.0 (`OCA\Chorus\Provider`): `RegisterToolProvidersEvent`,
  `IToolProvider`, `ToolDefinition`, `ToolResult`, `ToolContext`, `InvalidToolArgumentException`.
- Files provider: `files_list`, `files_read`, `files_write`, `files_create_folder`,
  `files_delete`.
- OCS capability `chorus` with the endpoint, the contract version and the MCP protocol versions.
- Specs in `openspec/specs/` for the provider contract, the MCP endpoint and the Files provider.
- Provider guide in `docs/writing-a-provider.md`.
- Provider contract 0.2.0: `ToolResult::list()` always gives `{"items": [...]}`, also for an
  empty list, where `data([])` gives `{}`.

### Changed

- Provider contract 0.2.0: the public tool name `<appId>_<name>` must match
  `^[a-z0-9][a-z0-9_]*$` and be 64 characters at most; app ids follow Nextcloud's rule
  (`^[a-z][a-z0-9_]*[a-z0-9]$`, so none starts or ends with `_`); when two apps publish the same
  public name, both tools are dropped instead of keeping the first one collected.
- Files provider: `files_write` and `files_create_folder` refuse a path whose parent folder does
  not exist with `Parent folder not found: /<parent>`, and a parent that is a file with
  `Not a folder: /<parent>`. `files_create_folder` no longer creates missing parent folders.
- Changes to the provider contract, the MCP endpoint, a provider's tools or the security model
  now go through an OpenSpec change instead of an RFC. The review rules are the same. Outside
  contributors do not need to write specs.

### Removed

- `docs/rfcs/`. RFC-0001 now lives on as the specs and the provider guide.
