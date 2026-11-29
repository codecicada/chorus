---
slug: wrap-empty-list-tool-results
title: Wrap empty list tool results
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), open items
---

## Why

`ToolResult::data()` wraps a non-empty list as `{"items": [...]}`, because MCP requires
`structuredContent` to be an object. An empty list is `[]` in PHP, the same value as an empty
array, so it becomes `{}`. A provider that returns a list therefore gives clients
`{"items": [...]}` most of the time and `{}` when the list is empty. A client that reads `items`
breaks on exactly the empty case.

The Files provider is not affected: `files_list` builds `{"path": ..., "items": [...]}` itself.

## What

- Give providers a way to say "this is a list" that survives emptiness, for example a
  `ToolResult::list(array $items)` that always returns `{"items": [...]}`.
- Decide whether `data([])` keeps returning `{}`. It is tested
  (`ToolResultTest::testEmptyDataEncodesAsAnObject`) and specified in `provider-contract`
  ("Empty data"), so changing it is a contract change.
- This touches `lib/Provider/`, so it needs a `MODIFIED` delta of the `ToolResult` requirement in
  `provider-contract`, a contract version bump and a CHANGELOG entry.

## Open questions

- Add `ToolResult::list()` (additive, minor bump), or change `data()` (breaking)?
- Is `items` the right key for every provider, or should the caller name it?
