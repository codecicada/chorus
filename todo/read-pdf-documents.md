---
slug: read-pdf-documents
title: Read PDF documents as text
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

PDF is a common format for invoices, contracts and letters. A client can find a PDF but cannot read
it.

## What

Last of ten planned changes. Needs `read-office-documents`, which adds the tool.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

Adds PDF to `files_read_document`. PHP has no PDF reader, so this starts with a spike.

**Spike:** try `smalot/pdfparser` (LGPL-3.0, active) on about 20 real PDFs, including scanned,
encrypted, damaged and very large ones. Measure text quality, time and memory.

**Go if:** text is usable on ordinary PDFs, and size limits keep bad files from exhausting PHP's
memory. Otherwise stop here and record why.

**If it goes ahead:**

- `scripts/package.sh` builds from git, which leaves `vendor/` out. The package needs a build step
  for runtime dependencies.
- Prefix the library's namespace, so it cannot clash with another app's copy.
- Return a clear "no text found" for scanned PDFs. Text recognition is out of scope.

## Open questions

- Which PDF library, if any? Decide after the spike. It would be Chorus's first runtime dependency.
