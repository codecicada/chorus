# Design

## ADR 1: Deck's CommentService

**Context.** The Deck provider (`lib/Providers/Deck/DeckToolProvider.php`) calls Deck's internal
services. Card comments are Nextcloud comments (`OCP\Comments\ICommentsManager`, object type
`deckCard`), and Deck wraps them in `OCA\Deck\Service\CommentService` (Deck 1.18.7):
`list(cardId, limit, offset)`, `create(cardId, message, replyTo)`, `update(cardId, commentId,
message)` and `delete(cardId, commentId)`, each returning a `DataResponse` of formatted comments.
It checks read access to the card, lets only the author edit or delete, checks that a reply's
parent is on the same card, and enforces `IComment::MAX_MESSAGE_LENGTH`.

**Decision.** The four tools call `CommentService` and map its exceptions as the card tools do
(scenarios "List comments", "Add a comment", "Someone else's comment"). The seam is the existing
provider class; no new class.

**Consequences.** The provider gains one more internal Deck dependency, covered by a stub and the
smoke test on Deck 1.18.7 and 1.19.3. Deck's activity and notifications for comments work as in
its web interface.

**Alternatives.** `ICommentsManager` directly: public, but Chorus would copy Deck's permission,
author and parent checks.

## ADR 2: Hints

**Decision.** `list_comments` readOnly; `add_comment` no hint; `update_comment` destructive and
idempotent; `delete_comment` destructive (scenario "Comment tools and hints").

**Consequences.** A `write` grant on `deck` can read and add comments, not change or delete them.
