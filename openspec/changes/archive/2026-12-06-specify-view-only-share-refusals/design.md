# Design

## Context

Nextcloud enforces "view without download" in WebDAV (`OCA\DAV\DAV\ViewOnlyPlugin`), not in the
file API. Chorus 0.17.3 checks `IShare::canSeeContent()` itself in `FilesToolProvider`,
`NotesToolProvider` and `WhiteboardToolProvider` before it reads content.

## Decision

State the rule once in `security-model` ("Content a share withholds"), next to "Tools act as the
user", and give each tool's error text in its provider spec. Specify the shipped behaviour as is.

## Consequences

The provider specs list every refusal text the code returns. A later provider that reads file
content through a share falls under the `security-model` rule.

## Alternatives

Only the provider specs: the rule would have to be inferred from three places, and a new provider
would not see it.
