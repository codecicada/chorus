---
slug: read-office-documents
title: Read Office documents as text
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

`files_read` accepts only UTF-8 text of at most 1 MiB, so a client can find an Office document with
`files_search` but cannot open it.

## What

Eighth of ten planned changes. Needs none of the others.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

**Tool:** `files_read_document` returns plain text from DOCX, XLSX, PPTX, ODT, ODS and ODP, in parts
that a client asks for by number.

**Build:** `lib/Providers/Files/Documents/`, using PHP's `ZipArchive` and `XMLReader`. No new
dependency. `files_read` stays as it is.

**Rules the spec must state:**

- Limit the file size, the unpacked size, the entry count and the output. Count unpacked bytes while
  reading, because the size a ZIP declares can be false.
- Never load external entities or make a network request.
- Refuse content a share withholds. Mark the whole result as untrusted.

**Done when:** tests with a ZIP bomb, an external entity and a damaged file each give a clear tool
error within the limits.

## Open questions

- Which limits for file size, unpacked size, entry count and output per part?
