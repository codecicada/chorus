# Design

## ADR 1: Where the provider plugs in

**Context.** `lib/Tools/BundledProviders.php` lists bundled providers by app id; Chorus builds a
provider only for users with that app enabled and publishes tools as `<appId>_<name>`. Sharing
belongs to the `files_sharing` app, which ships with Nextcloud.

**Decision.** A bundled provider in `lib/Providers/Shares/` under the app id `files_sharing`, so
tools are `files_sharing_<name>` and grants are set on `files_sharing` (scenario "Tool list and
hints").

**Consequences.** A user can hold `delete` on `files` and only `read` on sharing, or the other
way round.

**Alternatives.** Tools inside the Files provider under `files`: one grant could not tell
writing a file from giving it away.

## ADR 2: The public share manager

**Context.** `OCP\Share\IManager` (Nextcloud 34 and 35) creates, updates, finds and deletes
shares. `createShare()` and `updateShare()` run Nextcloud's own checks: a valid recipient, not
the user, not already shared, the expiry policy, and the sharing restrictions that the
`RestrictInteractionEvent` listeners apply (sharing disabled for the user, group-members-only,
no more permissions than the user holds). `files_sharing`'s `ShareAPIController` adds only the
default permissions, the file rule, and a shared lock on the node while it creates the share.

**Decision.** The provider builds the share with `newShare()`, sets the node from the user's
folder, `sharedBy` the user, the default permissions as the controller does
(`core/shareapi_default_permissions`, always with read; on a file without create and delete),
reads and writes an expiration as a day in the user's time zone (midnight there, as the
controller's `parseDate()`), locks the node shared during `createShare()`, and passes Nextcloud's
`GenericShareException`, `AlreadySharedException` and `\InvalidArgumentException` messages to
the client (scenarios "Share with a user", "Unknown recipient").

**Consequences.** No app class is called and no stub is needed. Nextcloud's messages are
translated into the user's language.

**Alternatives.** Repeating the policy checks in Chorus: they would drift from Nextcloud's.

## ADR 3: Ownership for changes

**Context.** `IManager::getShareById()` finds any share by id, and `updateShare()` and
`deleteShare()` do not check who calls them; the controller allows the owner and the user who
made the share.

**Decision.** `update_share` and `unshare` find the share by full id and refuse it, as not
found, unless the user is its owner or the user who made it (scenario "Someone else's share").

**Consequences.** A recipient cannot remove a share made with them; leaving a share is left for
later.

## ADR 4: No public links in this change

**Context.** A link or email share exposes a file to anyone who has the address, outside
Nextcloud's sign-in. Grants are per app and per level: `write` on `files_sharing` would cover both
sharing with a colleague and publishing to the internet.

**Decision.** `share` takes only `user` and `group` (an `enum` the schema enforces); listing
shows every type, with the link's `url`, never a password (scenario "Link refused").

**Consequences.** A client can tell the user what is public, but not publish. A later change can
add links with their own safeguards (a password or expiry the admin's policy requires).

## ADR 5: Hints

**Decision.** `list_shares` readOnly; `share` no hint (it adds access); `update_share`
idempotent (it sets fields); `unshare` destructive (it takes access away from someone else).

**Consequences.** `write` on `files_sharing` can share and change shares; removing one needs
`delete`.
