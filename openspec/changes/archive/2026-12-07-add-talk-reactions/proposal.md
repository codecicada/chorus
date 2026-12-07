# Proposal

- New tools `spreed_add_reaction` and `spreed_remove_reaction`: the user reacts to a chat message with one emoji, or takes their own reaction back.
- Messages gain `reactions` (emoji to count) and `myReactions` (the user's own emoji), in `spreed_list_messages` and every tool that returns a message.
- Talk's rules apply: its react permission, read-only conversations, the lobby, and only chat messages.

## Why

Reacting is the lightest answer in Talk, and the roadmap deferred it when the Talk provider shipped. Without it a client has to post a message to acknowledge one, and cannot see that others already did.

## Non-goals

- Who reacted: only counts and the user's own reactions.
- Threads, polls, conversation management: still out.
- Federated conversations: still refused.

## Impact

Two new tools at the `write` grant level. Two new message fields. No contract change.
