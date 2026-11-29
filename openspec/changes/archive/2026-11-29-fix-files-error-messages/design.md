# Design

## Context

`FilesToolProvider` returns two error texts that mislead the model:

- `The file has <size> bytes. files_read reads at most 1048576 bytes.` The provider declares
  the short name `read`; Chorus adds the `files_` prefix from the app id. The provider cannot
  know its public name, so the text is wrong if the prefix ever changes.
- `path must be a string` for a string that contains a NUL byte. The model reads it as a type
  error and has nothing to fix.

Both texts are in the `files-provider` spec, so the spec changes with the code.

## Decision

1. **Size error says "This tool".** `The file has <size> bytes. This tool reads at most
   1048576 bytes.` The limit stays in the text, built from `MAX_READ_BYTES`.
2. **Two path checks.** A non-string gives `path must be a string`. A string that contains
   `"\0"` gives `path must not contain a NUL byte`. The type check runs first.
3. **Keep the requirement title "Path must be a string".** The delta is a `MODIFIED` block
   with the same header. The requirement still covers how `path` is validated before any
   file access; the NUL byte rule is one more scenario under it. Renaming needs a `RENAMED`
   block plus a `MODIFIED` block under the new name, a larger diff for a wording change.

## Consequences

- A client that matched the old texts must update. The Files provider is not released yet
  (CHANGELOG: Unreleased), so no release note is needed.
- Unit tests pin both texts, so a later change to them shows up as a failing test.

## Alternatives

- **Pass the public tool name into the provider.** Rejected: the contract has no field for it,
  and adding one is a provider-contract change for a single error text.
- **Rename the requirement to "Path must be a string without NUL bytes".** Rejected: see
  Decision 3.
- **Bug-fix pull request without an OpenSpec change.** Rejected: the old texts are specified,
  so this changes specified behaviour.
