# Design

## Context

- An OOXML or OpenDocument document is a ZIP file of XML files. Nextcloud 34 and 35 list `zip` and
  `xmlreader` as required PHP modules (`apps/settings/lib/SetupChecks/PhpModules.php`, and
  `ext-zip` and `ext-xmlreader` in `composer.json`), so Chorus needs no new dependency.
- A document is input that someone else may have written. Measured on Nextcloud 35's image
  (PHP 8.5, libxml 2.9.14):
  - A ZIP entry that declares 10 bytes gives 3,000,000. PHP's ZIP stream does not check the size or
    the checksum.
  - 100 MiB of empty cells packs into 100 KiB and took over a minute to read.
  - One element with 40,000 attributes, a 93 KB file, held libxml for 45 seconds inside one call.
  - libxml keeps an error for every undeclared prefix, so a malformed file can fill memory.
- `ZipArchive` needs a file on disk, and `XMLReader` reads a stream only from PHP 8.4. Chorus
  supports 8.2.
- Nextcloud's file API does not refuse a share with download disabled. `files_read` checks it with
  `FilesToolProvider::assertCanSeeContent()`.

## Decision

Seam: `FilesToolProvider` in `lib/Providers/Files/`, with one more tool.

1. **A second tool, not a mode of `files_read`** ("Read a document"). `files_read` returns bare text
   and its spec promises UTF-8 files; a document needs a type and a part number.
2. **The result is an object**: `path`, `type`, `part`, `parts`, `text` ("A long document"). The
   whole result is untrusted.
3. **Parts have a fixed length in characters**, so a part number always names the same text and no
   UTF-8 character is split. Each call reads the whole document again to count the parts; nothing
   is cached.
4. **Limits**, each with its own error:

   | What | Limit | Scenario |
   |---|---|---|
   | File | 20 MiB, counted while copying | "A file over the limit" |
   | ZIP entries | 10,000 | "Too many entries" |
   | Unpacked bytes, of the entries it opens | 100 MiB, counted while reading | "ZIP bomb" |
   | XML nodes: elements, comments and the like | 3,000,000 | "Too many elements" |
   | Attributes | 250 on an element, 1,000 on nested ones | "Many attributes" |
   | Nested elements | 200 | "Deep nesting" |
   | Text | 10,000,000 characters (100 parts) | "A repeated cell or row" |
   | Sheet | 16,384 columns, 1,048,576 rows | "A repeated cell or row" |

   The limits on nodes and attributes bound the time. The first is near what a sheet of short values
   needs to reach the text limit, so few real documents meet it first. Text that is left out counts
   too, as libxml still reads it.
5. **Refuse a DOCTYPE** ("External entity"). No Office program writes one. `XMLReader` also runs
   without network access and never expands an entity.
6. **Check for a DOCTYPE and for many attributes before libxml sees the file**, on the unpacked
   bytes: inside libxml it is too late to stop. This works on UTF-8, so every file is read as UTF-8.
   One in UTF-16, which OOXML allows and Office does not write, counts as damaged.
7. **The content decides the type** ("The name does not matter"): the first bytes, then the
   OpenDocument `mimetype` entry or the OOXML content type of the main part.
8. **Two temporary files from `ITempManager`**: the document, and the entry being read. The reader
   removes both itself, also after an error, and does not wait for the end of the request. Shared
   strings go to `php://temp`, which PHP removes when it closes.
9. **`DocumentReader` comes from `OCP\Server::get()`**, not the provider's constructor, so only this
   tool builds it. `CardLookup` in the Contacts provider does the same.
10. **`assertCanSeeContent()` becomes public**, so both tools share one check ("A share that withholds
   content").

New modules, all in `Documents/`: `DocumentReader` (limits, type, clean-up), `Package`,
`MarkupGuard` and `XmlCursor` ("ZIP bomb", "External entity", "Many attributes", "Damaged
document"), `TextParts` ("A long document"), `FlowText` and `TableRows` with `OfficeOpenXml` and
`OpenDocument` ("Read a document", "Slides in order"), `Workbook`, `SharedStrings` and `CellFormats`
("Read a workbook"), and `DocumentException`. PDF would be one more reader beside `OfficeOpenXml`, chosen by its first bytes.

## Consequences

- A client can read the Office documents it finds.
- What the text does not show:
  - headers, footers, footnotes, comments, speaker notes, deleted text, and text in charts, SmartArt,
    embedded objects, pictures or drawings over a sheet;
  - list numbers and bullets, formatting, merged cells of DOCX and PPTX, and the count of
    repeated cells in a table inside a cell;
  - row numbers: empty rows in a row become one empty line;
  - which sheets, rows or slides are hidden: their text is there like the rest.
- XLSX numbers are the stored ones: 25 % reads `0.25`, and currency has no sign. Dates and times
  follow the cell's format and read `2026-12-23`, `2026-12-23 14:30:00`, `14:30:00` or, for a length
  of time, `26:30:00`. A formula shows its stored result; one without a result shows the formula.
- ODS cells show the text as the last program displayed it.
- The worst document within the limits holds a PHP process for some seconds: up to 18 seconds of
  CPU over some twenty hostile documents, on a busy 8-core laptop. It needs little memory, at most
  13 MiB there: `XMLReader` streams, and only the part asked for is kept.
- libzip reads the whole ZIP directory before the entry count is known. 260,000 entries took 0.3
  seconds and 145 MB, outside PHP's memory limit; 20 MiB can hold more.

## Alternatives

- **PhpSpreadsheet and PhpWord**: large dependencies that load whole documents into memory.
- **Nextcloud Office or an external converter**: not on every instance, and a network request.
- **`XMLReader::open('zip://...')`**: no temporary file for the entry, but no way to count its bytes.
- **Cut text over the limit and say so**: a client could take a cut spreadsheet for the whole one.
- **Templates and macro-enabled files**: the same XML, but not asked for. Each is one line in a
  type table later.
