---
slug: add-tool-call-log
title: Show users what their clients did
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Chorus keeps no record of tool calls, so a user cannot see what a client read, changed or deleted.

## What

Fifth of ten planned changes. Needs `cap-oauth-clients` and `cap-app-password-clients`, which
identify the client.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Shows:** each user's own calls in personal settings: time, client, tool, target and outcome.

**Build:**

- Contract 0.8.0: `ToolDefinition` gains `loggedArguments`, a list of argument names that are safe
  to store, such as `path` or `cardId`. The default is none, so an unknown provider leaks nothing.
- A table `chorus_tool_calls`, written from `ToolRegistry::callTool()`, which already sees every
  result and failure.
- A daily job that deletes entries after 30 days, and removal when a user is deleted.
- For write and delete tools, also dispatch `CriticalActionPerformedEvent`, so Nextcloud's audit log
  app records them for admins.
- Name the logged arguments of every bundled tool.

**Rules the spec must state:** never store content, messages, search terms or results. Shorten long
values. A failed log write is reported in the Nextcloud log and does not fail the call.

**Done when:** a test sends a marker string through every content argument and finds it nowhere in
the table.

## Open questions

- Log read calls too? Recommended: yes. Reads are how data leaves.
- Keep entries for how long? Recommended: 30 days.
