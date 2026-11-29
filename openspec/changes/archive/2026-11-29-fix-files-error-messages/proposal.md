# Proposal

- The `files_read` size error stops naming the tool.
- A path with a NUL byte gets its own error text.
- Unit tests assert both exact texts.

## Why

The model acts on error text. `files_read reads at most 1048576 bytes.` hard-codes a public
name that is wrong under another app id. A path with a NUL byte gets `path must be a string`;
it is a string, so the model cannot correct its call.

## What Changes

- Size error: `The file has <size> bytes. This tool reads at most 1048576 bytes.`
- NUL byte in `path`: `path must not contain a NUL byte`. A non-string keeps
  `path must be a string`.

## Non-goals

- No change to the size limit, path rules or other error texts.

## Capabilities

### Modified Capabilities

- `files-provider`: two error texts.

## Impact

`lib/Providers/Files/FilesToolProvider.php` and its unit tests.
