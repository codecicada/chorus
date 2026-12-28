# tool-call-log Specification

## Purpose

The log of every tool call that a user's MCP clients made: what an entry holds and never holds, how
long it stays, and who can read it. `provider-contract` says how a tool names the arguments the log
may keep.

## Requirements

### Requirement: One entry per call

Chorus SHALL record every `tools/call` that names a tool, read calls included, as one entry with the user, the time, the client, the tool, the target and the outcome. When a provider is called, the entry SHALL be stored before that, and SHALL get its outcome when the call ends. Recording SHALL NOT change what the client gets.

#### Scenario: A read call

- **WHEN** `alice` calls `files_read` with `{"path": "/a.md"}`
- **THEN** her log has one new entry with tool `files_read`, target `{"path": "/a.md"}` and outcome `ok`

#### Scenario: One search

- **WHEN** `alice` calls `chorus_search`, which searches several apps
- **THEN** her log has one new entry, for `chorus_search`

#### Scenario: A call that has not ended

- **GIVEN** `alice`'s client called `files_write` with `{"path": "/a.md", "content": "x"}`
- **WHEN** the call has not ended, or never does
- **THEN** her log has one entry with tool `files_write`, target `{"path": "/a.md"}` and outcome `started`

### Requirement: Outcomes

The outcome SHALL be `ok` for a result, `error` for an error result, `invalid` for arguments that break the schema or that the provider refuses with `InvalidToolArgumentException`, `refused` for a tool above the user's grant or the client's cap, `unknown` for a tool the user does not have, `failed` for any other exception, and `started` while the provider has not returned. A refused and an unknown tool SHALL give the client the same message.

#### Scenario: Refused tool

- **GIVEN** `alice` has grant `read` on `files`
- **WHEN** her client calls `files_write`
- **THEN** the client gets `Unknown tool: files_write`
- **AND** the entry has tool `files_write` and outcome `refused`

#### Scenario: Unknown tool

- **WHEN** a client calls `my_made_up_name`
- **THEN** the entry has outcome `unknown` and the tool `(unknown)`, and the name the client sent is not stored

#### Scenario: A provider throws

- **GIVEN** tool `demo_echo` throws a `RuntimeException`
- **WHEN** a user calls it
- **THEN** the entry has outcome `failed`

### Requirement: Target

The target SHALL hold the values of the tool's `loggedArguments` that were given, by name, and only texts, integers, booleans and lists of them. A text SHALL be cut to 200 characters and a list to 10 values, with `…` where something was cut off. Control characters, line separators and marks that change the direction of text SHALL be removed.

#### Scenario: Long value

- **WHEN** a client calls `files_read` with a `path` of 300 characters `é`
- **THEN** the stored path is 199 characters `é` and `…`

#### Scenario: Invalid arguments

- **WHEN** a client calls `notes_read` with `{"id": "some text"}`
- **THEN** the entry has outcome `invalid` and no target

### Requirement: Nothing else is stored

Chorus SHALL NOT store the value of an argument outside `loggedArguments`, a result, an error text, or the name of an unknown tool, in an entry or in an audit event.

#### Scenario: Content

- **WHEN** a client calls `notes_create` with `{"title": "Plan", "content": "Secret"}`
- **THEN** the entry has no target, and neither `Plan` nor `Secret` is stored

### Requirement: Client

An entry SHALL name the kind of client: `oauth` for a Chorus token, `app_password` for a Nextcloud app password, and `password` for any other sign-in. For the first two it SHALL also hold the client's reference (the OAuth grant id or the app password's id) and a copy of its name. A client whose name cannot be read SHALL still be logged.

#### Scenario: App password

- **GIVEN** `alice` has an app password named `Laptop`
- **WHEN** a client calls a tool with it
- **THEN** the entry has client kind `app_password` and name `Laptop`

#### Scenario: A client that is gone

- **GIVEN** an entry of the OAuth client `Claude`
- **WHEN** `alice` revokes the client
- **THEN** the entry still names `Claude`

### Requirement: A failed log write

An entry that cannot be written SHALL be reported as an error in the Nextcloud log, and the call SHALL end as it would have without the log.

#### Scenario: Database error

- **GIVEN** the log's table cannot be written
- **WHEN** a client calls `files_list`
- **THEN** the client gets the list, and the Nextcloud log has an error that names `files_list`

### Requirement: Open transactions

When a call leaves a database transaction open, Chorus SHALL store its outcome once the controller has returned, and its entry too when it could not be stored before the call. Chorus SHALL NOT commit that transaction, and SHALL roll it back only after the controller has returned and only when it is still open then, with a warning in the Nextcloud log that names the tool.

#### Scenario: A provider leaves a transaction open

- **GIVEN** tool `demo_open` begins a transaction and does not end it
- **WHEN** a client calls it
- **THEN** its entry has its final outcome, and the provider's changes are not stored

### Requirement: Audit event

For a tool that is not `readOnly` and whose provider was called, Chorus SHALL, when the call ends, dispatch `OCP\Log\Audit\CriticalActionPerformedEvent` with the user, the client, the tool and the outcome, and without the target. Its message SHALL be constant and its parameters SHALL be strings. A client's name SHALL NOT be able to close the quotes it is shown in.

#### Scenario: A write call

- **GIVEN** the audit app logs critical actions
- **WHEN** `alice`'s client `Laptop` calls `files_write` with `{"path": "/secret.md", "content": "x"}`
- **THEN** the audit log names `alice`, `Laptop`, `files_write` and `ok`
- **AND** the event does not hold `/secret.md`

#### Scenario: Calls that changed nothing

- **WHEN** a client calls `files_read`, or calls `files_write` without the grant for it
- **THEN** Chorus dispatches no audit event

### Requirement: Retention

A daily job SHALL delete entries older than 30 days. An hourly job SHALL delete the entries beyond the limits of "Limits per client". Deleting a user SHALL delete that user's entries.

#### Scenario: Old entries

- **GIVEN** an entry that is 31 days old and one that is 29 days old
- **WHEN** the daily job runs
- **THEN** only the second is left

#### Scenario: A busy client

- **GIVEN** `alice`'s client `Laptop` has 10,005 reads, her client `Phone` has 3, and `bob`'s client has 3
- **WHEN** the hourly job runs
- **THEN** `Laptop` has its newest 10,000 reads, and the entries of the other clients are all left

#### Scenario: Deleted user

- **WHEN** an admin deletes `alice`
- **THEN** none of her entries is left

### Requirement: Read own entries

`GET /ocs/v2.php/apps/chorus/api/v1/tool-calls` SHALL return the signed-in user's own entries, newest first, as `items`, with `next`, the value of `before` for the next page, null on the last. `limit` SHALL be 50 by default and at most 100. A request signed in with an app password or any Bearer token SHALL get 403, and one with a Chorus token 401. No route SHALL change or delete an entry.

#### Scenario: Paging

- **GIVEN** `alice` has 60 entries
- **WHEN** she requests the list and then the list with `before` set to `next`
- **THEN** she gets 50 entries, then the other 10 and `next` null

#### Scenario: Another user

- **WHEN** `bob` requests the list
- **THEN** it holds none of `alice`'s entries

#### Scenario: A client with an app password

- **WHEN** a client requests the list with `alice`'s app password
- **THEN** the response status is 403 and it holds no entry

### Requirement: Log section on the personal page

The personal settings page SHALL show the user's entries last on the page, with time, client, tool, target and outcome, load more on request, and say what is kept and for how long. It SHALL show every value as text and SHALL NOT parse it as HTML.

#### Scenario: A client with markup in its name

- **GIVEN** an OAuth client registered as `<img src=x onerror=alert(1)>` has called a tool
- **WHEN** the user opens the page
- **THEN** the page shows that name as text and runs nothing

#### Scenario: More entries than one page

- **GIVEN** the user has 60 entries
- **WHEN** the user opens the page and presses Show more
- **THEN** all 60 are listed and the button is gone

### Requirement: Limits per client

For each client of each user, the log SHALL keep the newest 10,000 changes, 10,000 reads and 1,000 rejected calls. A client is its kind and its reference. A change is a call whose provider was called and whose tool is not `readOnly`, a read is any other call whose provider was called, and a rejected call is one whose provider was not called. An entry stored without its kind of call SHALL count as a change.

#### Scenario: Reads do not replace changes

- **GIVEN** a client has 1 change, then 10,005 reads
- **WHEN** the hourly job runs
- **THEN** the change and the newest 10,000 reads are left

#### Scenario: Rejected calls have their own limit

- **GIVEN** a client has 1 change and 1 read, then 1,005 calls with outcome `unknown` or `refused`
- **WHEN** the hourly job runs
- **THEN** the change, the read and the newest 1,000 rejected calls are left

#### Scenario: Entries from before the kind was stored

- **GIVEN** an entry that an older version of Chorus stored
- **WHEN** Chorus is updated and the hourly job runs
- **THEN** the entry is left, and it counts as a change
