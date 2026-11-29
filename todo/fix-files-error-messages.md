---
slug: fix-files-error-messages
title: Fix two Files error messages
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), open items
---

## Why

Two error texts in `lib/Providers/Files/FilesToolProvider.php` tell the model the wrong thing,
and the model acts on error text:

- The size error reads `The file has <n> bytes. files_read reads at most 1048576 bytes.` The
  tool name is hard-coded. It is wrong if the provider is ever published under another app id.
- A path that contains a NUL byte gets `path must be a string`. It is a string, so the model has
  no way to correct its call.

## What

- Build the size error without a hard-coded public name, for example
  `The file has <n> bytes. This tool reads at most 1048576 bytes.`
- Give the NUL byte case its own message, for example `path must not contain a NUL byte`.
- Add unit tests that assert both exact texts. Today the tests check only `isError`.
- `MODIFIED` deltas in `files-provider`: "files_read reads UTF-8 text of at most 1 MiB" and
  "Path must be a string" (carry every scenario).

## Open questions

- Is this a bug fix (normal PR) or a change to a provider's tools (OpenSpec change)? The exact
  texts are in the `files-provider` spec, so the spec must change either way.
