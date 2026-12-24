# search-provider Specification

## Purpose

The Search provider lets MCP clients look for a text in the signed-in user's apps with one call.
Chorus bundles it under its own app id, `chorus`.

## Requirements

### Requirement: One read-only search tool

The provider SHALL publish `search`, readOnly, as `chorus_search`. It SHALL require `query` and take `apps` (app ids) and `limit` (1 to 25 hits per app, default 5). The result SHALL hold `searched`, the apps searched; `apps`, the apps with hits as `{app, items, more}`; and `warnings`. Each item SHALL be `{title, excerpt, link, ids}`.

#### Scenario: Hits in several apps

- **GIVEN** a file, a note and a Talk message that hold `zebra` in their name or text
- **WHEN** the user calls `chorus_search` with `query` `zebra`
- **THEN** `structuredContent.apps` holds the groups `files`, `notes` and `spreed`, each with its hit

#### Scenario: Named apps only

- **WHEN** the user calls `chorus_search` with `apps` `["notes"]`
- **THEN** `searched` is `["notes"]` and `apps` holds no other group

#### Scenario: Grant none on chorus

- **GIVEN** the user has grant `none` on `chorus`
- **WHEN** the user lists tools
- **THEN** `chorus_search` is not listed

### Requirement: Fixed list of search providers

The tool SHALL call only the Nextcloud search providers on a fixed list, each tied to the app that registers it and to one Chorus app: `files`, `calendar`, `contacts`, `notes`, `deck`, `spreed`, `news` or `collectives`. It SHALL NOT call any other, one that Nextcloud marks as external, or one whose id two apps register.

#### Scenario: A search provider outside the map

- **GIVEN** Nextcloud's search providers `users` and `settings`, and one of an app Chorus does not know
- **WHEN** the user calls `chorus_search`
- **THEN** none of them gets the query

#### Scenario: An external search provider

- **GIVEN** a search provider that `OCP\Search\IExternalProvider` marks as external
- **WHEN** the user calls `chorus_search`
- **THEN** it does not get the query

#### Scenario: An id that two apps register

- **GIVEN** an app Chorus does not know registers a search provider with the id `notes`, beside the Notes app's
- **WHEN** the user calls `chorus_search`
- **THEN** neither of the two gets the query

### Requirement: Only apps the user may read

The tool SHALL search an app only when it is enabled for the user and the user's effective grant on it is at least `read`, whatever the credential. Files found by tag SHALL need both on `files` and `systemtags`. The result SHALL NOT name an app it did not search or say that it has hits. Naming such an app in `apps` SHALL give the tool error that an unknown app gives.

#### Scenario: Grant none on Talk

- **GIVEN** the user has grant `none` on `spreed` and a Talk message holds `zebra`
- **WHEN** the user calls `chorus_search` with `query` `zebra`
- **THEN** the result holds no Talk title, excerpt, link or count, and does not name `spreed`

#### Scenario: An app the user may not search

- **GIVEN** the user has grant `none` on `spreed`
- **WHEN** the user calls `chorus_search` with `apps` `["spreed"]`, then with `["nosuchapp"]`
- **THEN** both give `Not an app to search: <app>. Apps to search: <the user's apps>`

#### Scenario: App limited to a group

- **GIVEN** Deck is enabled only for a group the user is not in, and the client signs in with an OAuth token
- **WHEN** the user calls `chorus_search`
- **THEN** `searched` does not hold `deck`

#### Scenario: Tag hits need both grants

- **GIVEN** the user has grant `read` on `files` and `none` on `systemtags`
- **WHEN** the user calls `chorus_search` with the name of a tag on one of their files
- **THEN** the result does not hold the tag's name

### Requirement: The user's own view

Hits SHALL be those Nextcloud's search gives the signed-in user. A hit that quotes or matches the content of a file in a share whose content the user may not see (`IShare::canSeeContent()` is false) SHALL be left out, and so SHALL one in a calendar in the trash bin.

#### Scenario: Another user's data

- **GIVEN** `alice`'s note holds `zebra` and is not shared with `bob`
- **WHEN** `bob` calls `chorus_search` with `query` `zebra`
- **THEN** the result does not hold the note

#### Scenario: A note in a share without download

- **GIVEN** `alice` shares a folder with `bob` with download disabled, `shareapi_allow_view_without_download` is off, and `bob` keeps it in his notes folder
- **WHEN** `bob` calls `chorus_search` with a word from the text of a note in it
- **THEN** the result does not hold the note, its text or a sign of it

#### Scenario: A calendar in the trash bin

- **GIVEN** the user deleted a calendar that holds the event `zebra`, and it is still in the trash bin
- **WHEN** the user calls `chorus_search` with `query` `zebra`
- **THEN** the result does not hold the event

### Requirement: Ids for follow-up tools

`ids` SHALL hold the ids that a hit's link or attributes carry and that Chorus tools take, and SHALL be an empty object when there are none.

#### Scenario: Ids for a follow-up tool

- **GIVEN** a note that holds `zebra`
- **WHEN** the user calls `chorus_search` with `query` `zebra`, then `notes_read` with the hit's `noteId`
- **THEN** `notes_read` returns that note

### Requirement: A failing search provider does not fail the search

When a search provider fails, the tool SHALL return the other hits, name the app in `warnings`, and log the failure. The warning SHALL NOT hold the failure's details.

#### Scenario: One failing search provider

- **GIVEN** Deck's comment search throws
- **WHEN** the user calls `chorus_search`
- **THEN** the other hits are returned and `warnings` holds one line that starts with `deck:`

### Requirement: Bounded, untrusted output

A result SHALL hold at most 100 hits, shared evenly between the apps searched, titles of at most 200 characters and excerpts of at most 300. `more` SHALL say that an app may have more hits. Titles, excerpts, links and ids SHALL be marked `untrusted`. A link that is not `http` or `https`, or is longer than 2,000 characters, SHALL be an empty string.

#### Scenario: Many hits

- **GIVEN** 30 notes that hold `zebra`
- **WHEN** the user calls `chorus_search` with `limit` 5
- **THEN** the group `notes` holds 5 items and `more` is `true`
