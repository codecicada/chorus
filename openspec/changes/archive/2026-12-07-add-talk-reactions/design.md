# Design

## Context

Talk has no public API for reactions. Its `ReactionController` calls `OCA\Talk\Chat\ReactionManager`: `addReactionMessage()` stores the reaction and notifies the author, `deleteReactionMessage()` marks it deleted and posts a `reaction_revoked` system message, and both check the message with `getCommentToReact()`. The controller requires the participant, no lobby, a writable conversation and `Attendee::PERMISSIONS_REACT` (256, split from the chat permission in Talk for Nextcloud 34). Nextcloud's comments manager accepts a reaction only if `IEmojiHelper::isValidSingleEmoji()` holds. `IComment::getReactions()` holds the emoji counts that Talk's own message API returns.

## Decision

- Extend `lib/Providers/Talk/TalkToolProvider.php`, the existing seam, with `add_reaction` and `remove_reaction`, calling `ReactionManager` (an internal class, named in a comment, as the provider already does for `ChatManager`). Scenarios: "Add a reaction", "Remove a reaction".
- Check in this order, as Talk's controller: read-only, lobby, `PERMISSIONS_REACT`; then the message through `ChatManager::getComment($room, ...)`, so a message of another conversation is `Not found` rather than an existence oracle; then the emoji through the public `IEmojiHelper`, so the error is clear. Scenarios: "Reactions follow Talk's rules".
- Adding a reaction the user already gave is a success with nothing changed, as Talk's 200. So `add_reaction` is idempotent. Removing one the user did not give is `Not found: reaction <emoji> on message <id>`, as Talk's 404.
- Both return the message, with the new fields. `reactions` comes from `IComment::getReactions()`, as a JSON object even when empty. `myReactions` comes from `ReactionManager::getReactionsByActorForMessages()`, one query per call. Scenario: "Message fields".
- Hints: neither readOnly nor destructive, so both need `write`; `openWorld` true, because others see the change and the author is notified, as for the other Talk message writes.

## Consequences

- Clients can acknowledge a message without posting one.
- Reaction emoji written by others are returned, but a single emoji carries no instructions, so they are not marked untrusted.
- A second removal fails, so `remove_reaction` is not idempotent.

## Alternatives

- Write through `ICommentsManager` directly: skips Talk's events and notification, and its system message on removal. Rejected.
- `destructive` for `remove_reaction`: it would need the `delete` grant to take back one's own emoji, which is reversible by adding it again. Rejected.
- Listing who reacted: names other users' reactions in bulk and grows the output. Left out.
