# Proposal

- New tool `spreed_create_conversation`: the user starts a group conversation with a name and other users, or opens a one-to-one conversation with one user.
- Talk's rules apply: its "who may start conversations" setting, its admin defaults and forced settings, and the sharing rules that decide whom a one-to-one may reach.
- The result is the conversation, in the shape `spreed_list_conversations` returns, so the client can post to its `token` at once.

## Why

The Talk provider writes only in conversations that already exist: a client cannot start a chat with a colleague or a team. The roadmap left this open when the provider shipped.

## Non-goals

- Public conversations, passwords and guest links.
- Groups, teams, e-mail, phone or federated participants: users only.
- Renaming, settings, adding people later, leaving or deleting.

## Impact

One new tool at the `write` grant level. No contract change.
