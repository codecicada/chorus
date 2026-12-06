# Design

## Context

The seam is `NewsToolProvider`, which already holds News's internal `FeedServiceV2` and
`FolderServiceV2` (News has no OCP API). In News 29.0.0:

- `FeedServiceV2::create($userId, $url, $folderId)` fetches the URL (with feed discovery on a web
  page), and throws `ServiceConflictException` (`Feed with this URL exists`) or
  `ServiceNotFoundException` (no feed). It saves the feed but not its items: News's API then calls
  `fetch($feed)`, and first `purgeDeleted($userId, time() - 600)`, so a feed deleted in the web
  interface less than 10 minutes ago does not block a new subscription.
- `find`, `update` and `delete` (from `Service`) take the user id and find only the user's own
  feeds and folders. `FolderServiceV2` has `create($userId, $name)` and `rename(...)`.
- News's API takes `folderId` on create and move without checking that the folder is the user's.
- News's database deletes a feed's items with the feed, and a folder's feeds with the folder
  (`ON DELETE CASCADE`). SQLite enforces it too, as Nextcloud turns foreign keys on.
- Fetching goes through Nextcloud's HTTP client, which refuses local addresses unless
  `allow_local_remote_servers` is set.

## Decision

Seam: `NewsToolProvider` in `lib/Providers/News/`, which already holds both services.

1. **News's services, News's API's steps** ("Add a feed"). `add_feed` purges, creates and fetches,
   as News's API does, so the new feed has its items at once.
2. **Chorus checks the folder** ("Unknown folder"). `add_feed` and `move_feed` find the folder
   among the user's own first, else `Not found: folder <id>`. News's API does not, and a feed in
   another user's folder would be lost to both users.
3. **Feeds come back as `news_list_feeds` lists them**, so a client needs no second call.
4. **http and https only.** `url` must start with `http://` or `https://`; News would try other
   schemes and fail with a less clear message.
5. **Hints.** `add_feed` and `create_folder` are plain writes (a second call adds nothing or a
   second folder). The renames and `move_feed` are idempotent. The deletes are destructive, so
   they need the `delete` grant, and their descriptions say what goes with them.
6. **Deletes are final**, as in News's API: `{"deleted": <id>}`, like the other providers.

New pieces: the methods above in the News stubs. No new dependency.

## Consequences

- With `write` on `news`, a user can subscribe, rename and move; deletes stay hidden until an admin
  grants `delete`.
- The server fetches the URL a user gives, as News's own subscribe dialog does.

## Alternatives

- **Call News's REST API (v1-3).** Rejected: an HTTP call to itself, with credentials the provider
  does not have; the services are what the API calls.
- **Mark deleted and purge later**, as the web interface does. Rejected: nothing in Chorus could
  undo it, so the delay would only make a deleted feed linger.
