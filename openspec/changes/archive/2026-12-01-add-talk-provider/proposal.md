# Proposal

- A bundled Talk provider under the app id `spreed`: list conversations, read, send, edit and
  delete messages, and mark a conversation read.
- Talk has no public chat API, so the provider calls Talk's internal services, named in a comment,
  and repeats the checks Talk's controllers make.
- Tools are `spreed_*`: the contract publishes tools under the app id, and Talk's is `spreed`.

## Why

Clients can reach the user's Deck, Notes and Calendar through Chorus, but not their chats.

## What Changes

- `lib/Providers/Talk/`, six tools with honest hints; stubs; Talk in the dev stack, CI and smoke.

## Non-goals

- No reactions, threads, polls, file shares, calls or conversation management (create, rename,
  participants). No federated conversations. No guests: Chorus users are signed in.

## Capabilities

### New Capabilities

- `talk-provider`: the six tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Talk/`, one line in `BundledProviders`, `tests/stubs/OCA/Talk/`, dev and CI
setup, smoke test, docs.
