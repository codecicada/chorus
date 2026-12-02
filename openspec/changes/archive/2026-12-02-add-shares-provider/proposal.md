# Proposal

- A bundled shares provider under the app id `files_sharing`: list the shares the user made and
  the ones made with the user, share a file or folder with a user or a group, change a share's
  permissions, expiry or note, and remove a share.
- Through the public `OCP\Share\IManager`, which enforces the admin's sharing policy.
- Public links and email shares are listed but not created: they expose files outside sign-in,
  and a per-app grant cannot tell them from sharing with a colleague.

## Why

Clients could not see who has access to the user's files, or give a colleague access.

## What Changes

- `lib/Providers/Shares/`, four tools; smoke round trip with a second user and a group.

## Non-goals

- No creating public links or email, federated, team, Talk or Deck shares; no passwords; no
  leaving or accepting shares made with the user.

## Capabilities

### New Capabilities

- `shares-provider`: the four tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Shares/`, one line in `BundledProviders`, smoke test, docs. No stubs and no
app to install: only `OCP` interfaces, and `files_sharing` ships with Nextcloud.
