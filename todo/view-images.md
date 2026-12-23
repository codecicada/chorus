---
slug: view-images
title: Let clients see images
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Many MCP clients can look at images, but Chorus can return only text.

## What

Ninth of ten planned changes. Needs none of the others.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tool:** `files_view_image` returns a scaled image the model can see.

**Build:** contract 0.9.0 adds `ToolResult::image()`, because results can only hold text today. The
Files provider scales with `OCP\IPreview`, which also keeps huge originals out of the response.

**Rules the spec must state:** limit the pixel and byte size, refuse content a share withholds, give
a clear error when an admin disabled previews, and mark the image as untrusted, since an image can
hold instructions.

## Open questions

- Which pixel and byte limits?
- Contract 0.9.0 assumes `add-tool-call-log` took 0.8.0. If this ships first, swap them.
