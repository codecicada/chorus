# Design

## Context

Seam: `ToolRegistry::callTool()`, the only way to a tool, called once per `tools/call` by `McpServer`.

`chorus_search` does not go through it for the apps it searches, so one search is one call. `callTool()` throws the same exception for an unknown tool and for one above the grant, and the client must keep seeing no difference. `Caller` knows the client's cap, but not the client.

## Decision

- **One place.** `callTool()` runs the former body in a private method and records in `finally`, so every way out is logged once. `catalog()` keeps the tools above the grant and marks them, which tells `refused` from `unknown` in the log only. Needed by "Outcomes".
- **`loggedArguments`** on `ToolDefinition`, default none, so a provider that says nothing leaks nothing. A name outside the schema drops the tool, because it would silently log nothing. Needed by "Target".
- **Arguments count as a target only after they passed the schema and the provider took them.** A value of the wrong type can carry content under a harmless name. Needed by "Invalid arguments".
- **`Log\ToolCallStore`** and the table `chorus_tool_calls` (migration `Version002500Date20261226000300`), indexed on user and id for the list and the cap, and on time for the cleanup. The client's name is copied into the row, since clients and app passwords get deleted. Needed by "A client that is gone".
- **`Log\ClientFinder`.** `Caller` carries the request's token, which holds the grant id. For an app password it reads the session key `app_password`, a convention of Nextcloud core and not public API, and asks `OCP\Authentication\Token\IProvider`. The session and not the header, because Nextcloud may accept the session and never check the header. Names are looked up only while an entry is written. Needed by "Client".
- **Open transactions.** Tried with a provider that leaves one open, on Nextcloud 34 and 35: whatever is written into it is gone after the request, the entry included. Nextcloud 35 rolls back the innermost level after the controller; 34 does nothing, and the transaction ends with the connection. So the log checks for an open transaction, keeps the entry in memory, and `WaitingCallsMiddleware` writes it in `afterController()`. What is still open then is rolled back first. That is right at this point and at no earlier one: the provider has returned and the client's answer is fixed, so no code is left that would commit, and the changes were lost either way. Nextcloud 35 made the same choice for one level. During the call the log touches no transaction. A warning names the tool, because the client was told that it worked. Needed by "A provider leaves a transaction open".
- **`CriticalActionPerformedEvent`** for write and delete tools that reached the provider, without the target: an admin learns that something changed, not what a user's files are called. A constant message with `%s` and string parameters only, because the audit app formats it with `vsprintf()` and Nextcloud 34 drops an entry with a null parameter. The client's name comes last and without double quotes, since an OAuth client picks its own. Needed by "Audit event".
- **`BackgroundJob\ToolCallCleanup`** daily, and a listener for deleted users. The cap of 10,000 is there because one client may make 600 calls a minute. Needed by "Retention".
- **`GET /api/v1/tool-calls`**, paged by id, for the signed-in user. 403 when the session holds `app_password`, or when the request carries a Bearer token: a sign-in app such as `user_oidc` can accept tokens that leave no app password in the session. No route deletes. Needed by "Read own entries".

## Consequences

- Each call costs one insert, and with OAuth one indexed query for the client's name: a median of 4 to 6 ms on a development instance with SQLite, where a `files_list` over HTTP takes about 200 ms. A write call, which also sends the audit event, took 4 ms on Nextcloud 34 and 12 ms on Nextcloud 35.
- A path is a target also when the call creates the file, so `files_write` and `files_create_folder` log the name of a new file or folder. The other names a client gives to new things are not logged, so `notes_create` shows no target.
- Talk rows name no conversation: the token of a public conversation is its join link. `news_add_feed` shows no address, which can hold a key.
- A client can push older entries over the cap by making 10,000 calls. They go when the daily job runs, and the flood itself stays visible.
- Entry ids count across all users, so a user can estimate how much others use Chorus, as with file and share ids in Nextcloud.
- A client that signs in with the login password can read the log, since it cannot be told from the user. So can a client that got a browser session from a sign-in app's token and then sends only the cookie.
- A fatal error or timeout inside a tool ends the request before the entry is written.

## Alternatives

- Log in `McpServer`: it cannot tell a refused tool from an unknown one, nor knows the logged arguments.
- Log everything but a list of excluded arguments: a new argument would leak until someone notices.
- A second database connection for the log: Nextcloud offers none to apps.
- The activity app's stream: it mails and shows entries elsewhere, and it is optional.
- Only the audit log: it is for admins, off by default, and users cannot read it.
