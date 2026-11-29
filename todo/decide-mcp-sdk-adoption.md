---
slug: decide-mcp-sdk-adoption
title: Decide whether Chorus moves to mcp/sdk
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), RFC gap 13
---

## Why

`lib/Mcp/McpServer.php` is a small stateless handler for `initialize`, `ping`, `tools/list` and
`tools/call`. Its doc comment says an OpenSpec change will decide whether Chorus moves to the
official PHP SDK (`mcp/sdk`) before it adds resources, prompts or server-to-client streams.
RFC-0001 had given that decision the number RFC-0002, which it also used for grants. Neither RFC
exists.

The archived design of `adopt-openspec-for-contract` keeps a related open question: should
providers publish MCP resources (for example `nc://notes/{id}`), or only tools? That question
decides whether the SDK is needed.

## What

- Decide, in a `design.md`, between keeping the handler and moving to `mcp/sdk`: what the SDK
  covers, what it costs (dependencies, Nextcloud's PHP versions, app store packaging), and what
  the `mcp-endpoint` spec would have to change.
- Decide whether providers publish resources or prompts. If yes, that is its own requirement in
  `provider-contract` and a contract version bump.
- If the decision is to move, `MODIFIED` deltas in `mcp-endpoint` for every behaviour the SDK
  changes (error forms, capabilities, version negotiation), checked against `scripts/smoke.sh`.
- If the decision is to stay, a requirement or design note that records why, and an updated
  comment in `McpServer.php`.

## Open questions

- Is the SDK stable enough, and does it support the protocol versions Chorus serves
  (`2025-11-25`, `2025-06-18`, `2025-03-26`)?
- Can the SDK run statelessly inside a Nextcloud controller, without its own HTTP server?
- Resources only for providers that ask, or a resource per tool result?
