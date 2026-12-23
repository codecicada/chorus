# Proposal

- One new read-only tool, `files_read_document`: the text of a DOCX, XLSX, PPTX, ODT, ODS or ODP
  document.
- Long text comes in numbered parts of 100,000 characters.
- Hard limits on size, unpacked size, entries, XML and text, because a document is untrusted
  input.

## Why

`files_read` accepts only UTF-8 text of at most 1 MiB. A client can find an Office document with
`files_search` but cannot open it.

## What Changes

- A reader in `lib/Providers/Files/Documents/`, with PHP's `ZipArchive` and `XMLReader`.
- `files_read` stays as it is.

## Non-goals

- No PDF, old binary formats, templates or macro-enabled files.
- No writing, layout, images, notes or comments.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `files-provider`: the document tool.

## Impact

`lib/Providers/Files/`, its tests, smoke, README. No new dependency.
