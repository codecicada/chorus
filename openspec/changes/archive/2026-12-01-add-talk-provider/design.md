# Design

## ADR 1: Where the provider plugs in

**Context.** `lib/Tools/BundledProviders.php` lists bundled providers by app id; Chorus builds a
provider only for users with that app enabled and publishes its tools as `<appId>_<name>`.

**Decision.** A bundled provider in `lib/Providers/Talk/` under Talk's app id `spreed`, so the
tools are `spreed_<name>` and grants are set on `spreed` (scenario "Tool list and hints").

**Consequences.** The tool prefix is the app id, as for every provider; a Talk-maintained
provider would register under `spreed` too and replace this one without a rename.

**Alternatives.** A `talk_` prefix: needs a provider-contract change that separates the prefix
from the app id, for one provider.

## ADR 2: Talk's internal services, named in a comment

**Context.** `OCP\Talk` only creates and deletes conversations. Chat lives in Talk's internal
`OCA\Talk\Manager::getRoomsForUser()` and `getRoomForUserByToken()`,
`Service\ParticipantService::getParticipant()` and `updateLastReadMessage()`,
`Chat\ChatManager::getHistory()`, `getComment()`, `sendMessage()`, `editMessage()`,
`deleteMessage()` and `getUnreadCount()`, `Chat\MessageParser` and `Chat\Notifier` (Talk 24.0.8,
the same signatures in 25.0.8).

**Decision.** The provider calls these, with a comment naming them, and maps
`RoomNotFoundException`, `ParticipantNotFoundException` and `OCP\Comments\NotFoundException` to
tool errors. Unit tests use stubs in `tests/stubs/OCA/Talk/`; the smoke test runs Talk 24 on
Nextcloud 34 and Talk 25 on 35.

**Consequences.** A Talk release that changes these signatures breaks the provider; CI on 35 shows
it early.

**Alternatives.** Talk's OCS API over HTTP from inside Nextcloud: needs the user's credentials.
Calling `ChatController` directly: its checks run in middleware, which a direct call skips.

## ADR 3: The provider repeats the controllers' checks

**Context.** `ChatManager` checks nothing: Talk's `InjectionMiddleware` checks participation,
read-only and changelog rooms, the chat permission and the lobby, and `ChatController` checks the
author, moderator and age rules for edits and deletes.

**Decision.** The provider makes the same checks before each call: participant via
`getParticipant()`; read-only via `Room::getReadOnly()` and `TYPE_CHANGELOG`; chat permission via
`Attendee::PERMISSIONS_CHAT`; the lobby via `RoomService::validateLobbyTimer()`,
`getLobbyState()`, moderator or `PERMISSIONS_LOBBY_IGNORE`; edit and delete as in `ChatController`
(author, or moderator outside one-to-one; verb `comment` or `object_shared`; edits within one day
outside note-to-self). Federated rooms are refused: Talk sends their calls through a proxy
(scenarios "Read-only conversation", "Someone else's message").

**Consequences.** A check Talk adds later is not made here until the provider learns it; unit
tests pin each check.

**Alternatives.** Trusting `ChatManager`: lets a read-only participant post.

## ADR 4: Plain-text messages, chat messages only

**Context.** `MessageParser` returns rich text with placeholders (`{mention-user1}`) and
parameters, and includes system messages and deleted messages.

**Decision.** `list_messages` keeps messages whose parsed type is `comment`, visible and not
expired, and writes each placeholder as its parameter's name, with `@` before mentions. It
returns them oldest first, paging back with `before` (scenarios "List messages", "Older
messages").

**Consequences.** A page can hold fewer than `limit` messages when system messages fall in it.
Formatting (Markdown) stays as the author wrote it.

**Alternatives.** Talk's full message array: dozens of fields per message, most for its UI.

## ADR 5: Hints

**Decision.** `list_conversations` and `list_messages` readOnly; `send_message` no hint (it adds);
`mark_as_read` idempotent (it moves a marker); `edit_message` destructive and idempotent (it
overwrites); `delete_message` destructive.

**Consequences.** `write` on `spreed` can post and mark read; `delete` is needed to edit or delete.
