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

## Spike result, 2026-12-26: no-go

Text is good on most ordinary PDFs, but neither library can be kept within limits on a hostile one.

**Setup.** `prinsfrank/pdfparser` 4.11.0 and `smalot/pdfparser` 2.15.0 on PHP 8.5, in the Nextcloud 34
image. Every parse ran in its own container: no network, one CPU of a 2017 laptop, 768 MiB, and
`memory_limit=512M`. The 48 ordinary, encrypted and damaged files came from the public test files of
both libraries and of Mozilla's pdf.js. The hostile files were generated. The bar was 512 MiB and
30 seconds, or a clean refusal.

**Hostile files:**

| | prinsfrank | smalot |
|---|---|---|
| 32 files, library defaults (smalot with a 64 MiB decode limit) | 14 over the bar | 12 over the bar |
| The same 32, with prototype guards | all within the bar | not tried |
| 10 more, written against the guards | 2 over the bar, 0 after tuning | not tried |
| 9 more, written against the tuned guards | 3 over the bar | not tried |

- PHP cannot catch its own out-of-memory error, so such a file ends the whole request.
- The guards limited file parts before the library read them: file size, decoded size, filters, object
  size, text operators, strings, and time and memory at every read and between pages.
- The last three files are under 1 MB, the smallest 1.6 KB. Each kept a single library call busy for
  over 90 seconds, where Chorus has no point to stop it. Each round of guards needed new limits copied
  from the library's internals, and the next round still got through.
- smalot parses the whole file in one call and has no public interface to put such guards behind.

**Ordinary files:**

- Both read Word, LibreOffice, Chrome and invoice PDFs well, mostly in under a second and 16 MiB. A
  352-page book took 4.6 and 3.4 seconds.
- prinsfrank silently lost 70% of the characters of a 158-page LaTeX thesis. In a 23-page paper, 77%
  of the long lines came out without spaces between words.
- smalot turned the 551 words of a Google Docs export into 51, because it dropped the spaces. None of
  the spacing settings tried helped. It also refuses every encrypted file, even one that opens without
  a password.
- The tuned guards refused 4 ordinary files that the library can read, the thesis among them. They also
  refused every encrypted file, because its content cannot be checked before the library decrypts it.

**Not tested:** a scan without any text layer, and smalot with guards of our own.

**Try again when one of these is true:**

- Parsing can run outside the web request, in a process with its own memory and time limit. `pdftotext`
  in such a process is an option where an admin installed it.
- A library limits decoded bytes, operators and time for the whole document, inside its own loops.
- Nextcloud offers PDF text through a public API.

Then repeat the hostile files, and check for lost characters and missing spaces. A client must not get
a mostly empty text as if it were complete.

## Open questions

- Which PDF library, if any? Neither one tested, for now. It would be Chorus's first runtime dependency.
