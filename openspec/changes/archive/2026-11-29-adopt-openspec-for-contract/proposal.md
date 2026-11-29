# Proposal

- Turn RFC-0001 into three specs that match today's code.
- Make an OpenSpec change the one proposal process for behaviour other apps depend on.
- Outside contributors still send plain pull requests; maintainers write spec deltas.

## Why

Two proposal systems would drift apart. Behaviour other apps depend on needs one written source
that each change is diffed against.

## What Changes

- Add specs for the provider contract, the Files provider and the MCP endpoint, from the code.
- Remove `docs/rfcs/`; move the provider guide to `docs/writing-a-provider.md`.
- Governance, contributing docs, README, CODEOWNERS and the PR template describe OpenSpec. Review
  rules stay the same.

## Non-goals

- No PHP behaviour change. Gaps become open items.
- No new requirement for outside contributors.

## Capabilities

### New Capabilities

- `provider-contract`: how apps register tools and what Chorus guarantees.
- `files-provider`: the five Files tools.
- `mcp-endpoint`: the HTTP endpoint and its MCP methods.

### Modified Capabilities

None.

## Impact

Docs and `openspec/` only. Two PHP comments change.
