# Design

## Context

The seam is `NewsToolProvider`, which holds News's internal `ItemServiceV2`, `FeedServiceV2` and
`FolderServiceV2` (News has no OCP API).

News's API v1-3 against the fourteen News tools:

- Folders (list, create, rename, delete, mark read) and feeds (list, create, delete, move, rename,
  mark read) are all covered.
- Items: list, mark read or unread, star or unstar, one or many, and mark all read are covered.
  Not covered: `oldestFirst` on `GET /items`, and `GET /items/updated?lastModified=`.
- Feed filters, `GET|POST|DELETE /feeds/{feedId}/filter`, user-level since News 28.4.0, are not.
- The updater (`GET /feeds/update`, `GET /feeds/all`, `GET /cleanup/before-update`,
  `/after-update`) needs an admin: its methods lack `NoAdminRequired`.
- `status`, `version` and `favicon` are utilities.

In News 29.0.0, which Chorus targets, `FilterService` (unchanged on News's main branch since):

- `findByFeedId($userId, $feedId)` gives the feed's `Filter` or `null`; it joins the user's feeds.
- `sanitizeAndValidateFilterKeywords($title, $body, $url)` takes comma-separated strings, trims
  and dedupes them, and throws `ServiceValidationException` past 100 keywords, 128 characters a
  keyword or 2,048 a field.
- `insert`, `update($userId, $filter)` and `delete($userId, $id)` come from `Service`.
- `clearAndReapplyFilter($userId, $feedId)` clears the `filtered` flag on the feed's items,
  flags the ones that match and marks them read, and returns how many it marked. It never marks
  an item unread. News's API calls it after every save and delete.
- `FeedServiceV2::fetch` applies the filter to new items. Filtered items stay in item lists.

The trigger: a scheduled briefing called `news_mark_read` with `feedId` and `newestItemId`. The
tool answered `Use news_mark_all_read to mark a feed, a folder or everything read`, as its spec
says, and `news_mark_all_read` then worked.

## Decision

Seam: `NewsToolProvider` in `lib/Providers/News/`, with `FilterService` as a fifth service.

1. **No change to `news_mark_read`** (scenario "Bulk marking needs the other tool"). Its
   description and its error already name `news_mark_all_read`. The fault was the briefing's
   instructions, which named the wrong tool; the fix belongs there.
2. **Add feed filters only** ("Read a feed's filter", "Set a filter"). Of what News's API has and
   Chorus lacks, only filters are user-level and useful to a client acting for the user.
3. **Two tools, not three.** `set_feed_filter` with no keywords removes the filter, as News's own
   save does when every field is empty, so there is no `delete_feed_filter`.
4. **Keywords as lists of strings**, not News's comma-separated text ("A comma in a keyword"). A
   keyword with a comma would be split by News, so the provider refuses it.
5. **News validates the rest** ("Too many keywords"). Its `ServiceValidationException` message is
   the tool error.
6. **`set_feed_filter` is destructive and idempotent.** It marks matching unread items read, and
   removing the filter does not mark them unread. Like `news_mark_all_read`, it needs the
   `delete` grant ("A write grant does not set filters").
7. **The result says what it did**: the filter as saved and `marked`, the count
   `clearAndReapplyFilter` returns.

New pieces: `FilterService`, `Filter` and `ServiceValidationException` in the News stubs. No new
dependency.

## Consequences

- An agent can hide a feed's sponsored posts or deals at the source.
- A wide keyword can mark many unread items read at once; the hint and the description say so.

## Alternatives

- **Make `news_mark_read` accept `feedId` and `newestItemId`.** Rejected: two tools would then mark
  a feed read, and the non-destructive `mark_read` (granted with `write`) would do the destructive
  bulk mark that `mark_all_read` keeps behind `delete`.
- **Mirror the API with three tools and comma-separated strings.** Rejected: one more tool to
  choose from, and a format that splits a keyword without telling the client.
- **A feed refresh tool from the updater.** Rejected: News keeps it for admins and background jobs.
