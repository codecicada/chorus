# Design

## Context

Nextcloud's public `OCP\Talk\IBroker::createConversation()` creates a conversation whose members are all moderators, and Talk's backend for it skips Talk's "who may start conversations" setting (`start_conversations`) and the admin defaults. Talk's own `RoomController::createRoom()` does the following, the same in Talk 24.0.8 (Nextcloud 34) and 25.0.8 (Nextcloud 35):

- It refuses a user `Config::isNotAllowedToCreateConversations()` names.
- It checks invitations with `InvitationService::validateInvitations()`. A user invitation is valid when the user exists and is not the bridge bot.
- It reads the admin defaults from `RoomPresets\DefaultPreset` and lets `RoomPresets\Forced` override them.
- It calls `RoomService::createConversation()`, which adds the creator as owner.
- It adds the members with `ParticipantService::addInvitationList()`.

For a one-to-one, it calls `RoomService::createOneToOneConversation()`. That reuses an existing one-to-one, and refuses a user that `IShareManager::currentUserCanEnumerateTargetUser()` hides.

## Decision

- Extend `lib/Providers/Talk/TalkToolProvider.php`, the existing seam, with `create_conversation`. It calls the internal Talk classes listed above, named in a comment, as the provider already does for `RoomService` and `ChatManager`. Scenarios: "Create a group conversation", "Open a one-to-one conversation".
- **Group:**
  - Check `isNotAllowedToCreateConversations()` first.
  - Then validate every participant, so an invalid one refuses the call before anything is created. Talk would create the conversation and report the invalid ones.
  - Then create with each `Parameter` as `Forced::forceParameter(DefaultPreset value)`. SIP is disabled unless it is forced or the user may enable it, as Talk does.
  - Scenario: "Conversation creation follows Talk's rules".
- **One-to-one:** check that the user exists and is not the bridge bot, then call `createOneToOneConversation()`. A user hidden by the sharing rules gets the same `Not found: user <id>` as an unknown one, so the tool reveals no more than Talk.
- **Result:** the provider's existing `conversation()` shape, with `name` marked untrusted: a one-to-one's name is the other user's display name.
- **Hints:** none, so the tool needs `write`. `openWorld` is true: participants are notified. It is not idempotent, because each group call creates a new conversation.

## Consequences

- A client can start a chat and post to its token in the next call.
- Each `group` call makes a new conversation, even with the same name, as Talk does.
- The provider depends on four more internal Talk classes: `Config`, `InvitationService`, `DefaultPreset` and `Forced`. Talk 24 and 25 agree on every signature used.

## Alternatives

- **`IBroker::createConversation()`:** it is public, but makes every participant a moderator and skips Talk's creation setting and defaults. Rejected.
- **Partial success, as Talk's 202 with `invalidParticipants`:** a client would have to inspect the result to learn that someone was left out. Rejected for a refusal that creates nothing.
- **Public conversations:** they bring passwords, Talk's password policy and guest links to a tool an agent calls. Left out.
