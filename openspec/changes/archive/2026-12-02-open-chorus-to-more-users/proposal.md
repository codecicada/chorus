# Proposal

- An admin chooses the fallback grant, `none` or `read`, for apps without a grant: occ, admin
  API and settings page. It stays `read`, so upgrades change nothing.
- With `none`, Chorus can be enabled for every user and opens nothing until apps are granted,
  including apps a later release adds.
- A `security-model` spec states what Chorus guarantees and what an admin decides.

## Why

The fallback `read` is fixed in code, so enabling Chorus for more users opens every app to them.

## What Changes

- `lib/Grants/` fallback setting, `occ chorus:grant:fallback`, API, page, smoke, README.

## Non-goals

- No `write` or `delete` fallback, no per-tool grants, no change to Nextcloud's app enablement.

## Capabilities

### New Capabilities

- `security-model`: who reaches Chorus, what a tool may do, credentials, opening up.

### Modified Capabilities

- `grants`: the fallback grant is a setting.

## Impact

`lib/Grants/`, `GrantsApiController`, a command, admin page, smoke, README.
