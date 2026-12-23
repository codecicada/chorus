# files-provider Delta

## ADDED Requirements

### Requirement: files_read_document reads Office documents as text

The provider SHALL publish the readOnly tool `files_read_document`, with a required string `path` and an optional integer `part` from 1 to 100 (default 1). It SHALL return `{"path", "type", "part", "parts", "text"}` for a DOCX, XLSX, PPTX, ODT, ODS or ODP document, where `type` is `docx`, `xlsx`, `pptx`, `odt`, `ods` or `odp`. `untrusted` SHALL be `*`. A folder SHALL give `Not a file: /<path>`. A file in a share whose content the user may not see SHALL give `Not permitted: /<path>`.

#### Scenario: Read a document

- **GIVEN** `report.docx` holds the paragraph `Costs` and a table with the row `Rent`, `1200`
- **WHEN** a user calls `files_read_document` with path `report.docx`
- **THEN** `structuredContent` is `{"path": "/report.docx", "type": "docx", "part": 1, "parts": 1, "text": "Costs\nRent\t1200"}`

#### Scenario: The name does not matter

- **GIVEN** `data.xlsx` is an ODT document
- **WHEN** a user calls `files_read_document` with path `data.xlsx`
- **THEN** `structuredContent.type` is `odt`

#### Scenario: A share that withholds content

- **GIVEN** `Shared/plan.docx` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `files_read_document` with path `Shared/plan.docx`
- **THEN** the client gets the tool error `Not permitted: /Shared/plan.docx` and no content

### Requirement: Document text keeps its structure

A paragraph SHALL be one line. A table or sheet row SHALL be one line with a tab between cells, and empty cells before a filled one SHALL keep their tab. A sheet SHALL start with the line `Sheet: <name>` and a slide with `Slide <number>`, in the document's order. A formula SHALL show its stored result. In XLSX, a cell with a date or time format SHALL show `YYYY-MM-DD`, `HH:MM:SS` or both. Deleted text, headers, footers, footnotes, speaker notes and comments SHALL be left out.

#### Scenario: Read a workbook

- **GIVEN** the sheet `Costs` of an XLSX workbook has the row `Rent`, an empty cell, a formula with the stored result `2400`, and a cell with a date format and the stored number `46379`
- **WHEN** a user reads it with `files_read_document`
- **THEN** `text` is `Sheet: Costs\nRent\t\t2400\t2026-12-23`

#### Scenario: Formula without a stored result

- **GIVEN** a program saved an XLSX workbook with the formula `SUM(A1:A2)` and no result
- **WHEN** a user reads it with `files_read_document`
- **THEN** the cell shows `=SUM(A1:A2)`

#### Scenario: Slides in order

- **GIVEN** a PPTX presentation shows `slide2.xml` before `slide1.xml`
- **WHEN** a user reads it with `files_read_document`
- **THEN** the text of `slide2.xml` comes first, under `Slide 1`

### Requirement: Long document text comes in parts

A part SHALL have 100000 characters, and the last one the rest. `parts` SHALL be the number of parts, at least 1. A part SHALL never split a UTF-8 character, and the parts in order SHALL give the whole text. A `part` over `parts` SHALL give `There is no part <part>. The document has <parts>: /<path>`.

#### Scenario: A long document

- **GIVEN** `book.odt` has 240004 characters of text
- **WHEN** a user calls `files_read_document` with path `book.odt` and part `3`
- **THEN** `part` is 3, `parts` is 3 and `text` has the last 40004 characters

#### Scenario: A part that does not exist

- **GIVEN** `book.odt` has 3 parts
- **WHEN** a user calls `files_read_document` with path `book.odt` and part `4`
- **THEN** the client gets the tool error `There is no part 4. The document has 3: /book.odt`

### Requirement: Document size is limited

`files_read_document` SHALL read at most 20971520 bytes, 10000 ZIP entries, and 104857600 unpacked bytes over the entries it opens. Over a limit it SHALL give the tool error `The document has more than <limit> <what>, the most this tool reads: /<path>`. It SHALL count the bytes it reads and unpacks, and SHALL NOT rely on a cached or declared size. It SHALL remove its temporary files after every call.

#### Scenario: A file over the limit

- **GIVEN** `big.docx` has 20971521 bytes, and the file cache says it has 10
- **WHEN** a user calls `files_read_document` with path `big.docx`
- **THEN** the client gets the tool error `The document has more than 20971520 bytes, the most this tool reads: /big.docx`

#### Scenario: ZIP bomb

- **GIVEN** the main part of `bomb.docx` declares 100 bytes and unpacks to more than 104857600
- **WHEN** a user calls `files_read_document` with path `bomb.docx`
- **THEN** unpacking stops at the limit
- **AND** the client gets the tool error `The document has more than 104857600 unpacked bytes, the most this tool reads: /bomb.docx`

#### Scenario: Too many entries

- **GIVEN** `many.docx` is a ZIP file with 10001 entries
- **WHEN** a user calls `files_read_document` with path `many.docx`
- **THEN** the client gets a tool error that names the limit of 10000 ZIP entries

### Requirement: Document content is limited

`files_read_document` SHALL read at most 3000000 XML nodes (elements, comments and the like) over the entries it opens, 200 levels of nested elements, 250 attributes on an element and 1000 on nested ones, 10000000 characters of text, and 16384 columns and 1048576 rows with text in a table or sheet. Over a limit it SHALL give the same kind of tool error as for size. Repeated cells and rows SHALL count as often as they repeat.

#### Scenario: Too many elements

- **GIVEN** the sheets of `empty.xlsx` have more than 3000000 empty cells together
- **WHEN** a user calls `files_read_document` with path `empty.xlsx`
- **THEN** the client gets a tool error that names the limit of 3000000 XML nodes

#### Scenario: Many attributes

- **GIVEN** the main part of `wide.docx` has an element with 40000 attributes
- **WHEN** a user calls `files_read_document` with path `wide.docx`
- **THEN** the client gets a tool error that names the limit of 250 attributes, before the XML is parsed

#### Scenario: Deep nesting

- **GIVEN** the main part of `deep.docx` nests elements more than 200 levels deep
- **WHEN** a user calls `files_read_document` with path `deep.docx`
- **THEN** the client gets a tool error that names the limit of 200 levels

#### Scenario: A repeated cell or row

- **GIVEN** `repeat.ods` holds one cell with text and `number-columns-repeated` `1000000`
- **WHEN** a user calls `files_read_document` with path `repeat.ods`
- **THEN** the client gets a tool error that names the limit of 16384 columns

#### Scenario: Empty cells and rows repeated to the end of the sheet

- **GIVEN** `normal.ods` ends with an empty row and `number-rows-repeated` `1048570`
- **WHEN** a user calls `files_read_document` with path `normal.ods`
- **THEN** the client gets the text, without those rows

### Requirement: Documents never load anything from outside

`files_read_document` SHALL NOT load an external entity or a DTD, follow a link in a document, or make a network request. It SHALL refuse a document with a DOCTYPE in a file it reads, with `The document has a DOCTYPE, which this tool refuses: /<path>`.

#### Scenario: External entity

- **GIVEN** the main part of `xxe.docx` declares the external entity `file:///etc/passwd` and uses it
- **WHEN** a user calls `files_read_document` with path `xxe.docx`
- **THEN** the client gets the tool error `The document has a DOCTYPE, which this tool refuses: /xxe.docx`
- **AND** the entity is not loaded

### Requirement: Unreadable documents are clear tool errors

`files_read_document` SHALL tell apart, from the content and not the name, a damaged document, one with a password, an old binary Office format and any other type of file, and give a tool error for each that ends with `: /<path>`. A failed ZIP checksum or a missing part SHALL count as damage. No error SHALL hold text from the document or a server path.

#### Scenario: Damaged document

- **GIVEN** `cut.docx` is a DOCX document without its last 40 bytes
- **WHEN** a user calls `files_read_document` with path `cut.docx`
- **THEN** the client gets the tool error `The document is damaged: /cut.docx`

#### Scenario: Document with a password

- **GIVEN** `secret.docx` was saved with a password
- **WHEN** a user calls `files_read_document` with path `secret.docx`
- **THEN** the client gets the tool error `The document is protected with a password: /secret.docx`

#### Scenario: Old binary format

- **GIVEN** `letter.docx` is a Word 97 document
- **WHEN** a user calls `files_read_document` with path `letter.docx`
- **THEN** the client gets the tool error `An old binary Office format (such as .doc, .xls or .ppt), which this tool cannot read. Save it as DOCX, XLSX or PPTX first: /letter.docx`

#### Scenario: Another type of file

- **GIVEN** `scan.docx` is a PDF file
- **WHEN** a user calls `files_read_document` with path `scan.docx`
- **THEN** the client gets the tool error `Not a DOCX, XLSX, PPTX, ODT, ODS or ODP document: /scan.docx`
