# Proposal

- Check the public name `<appId>_<name>` as a whole: pattern and 64 characters at most.
- App ids follow Nextcloud's own app id rule, so none starts with `_`.
- Two apps that produce the same public name both lose that tool, whatever the order.

## Why

Public names reach 113 characters and can start with `_`. App `a` tool `b_c` and app `a_b` tool
`c` both give `a_b_c`; registration order picks the winner.

## What Changes

- `ToolRegistry` validates the public name and the app id, and drops cross-app collisions.
- Provider contract 0.2.0, CHANGELOG entry, provider guide.

## Non-goals

- No change to the provider's own tool name rule.
- Duplicates within one app: the first is still kept.

## Capabilities

### Modified Capabilities

- `provider-contract`: tool naming, app id check, duplicate tool names, contract version.

## Impact

`lib/Tools/ToolRegistry.php`, `lib/Provider/Contract.php`, tests, docs.
