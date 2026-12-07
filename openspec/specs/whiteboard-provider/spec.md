# whiteboard-provider Specification

## Purpose

The Whiteboard provider lets MCP clients read the signed-in user's whiteboards and draw on them.
Chorus bundles it under the app id `whiteboard`. A board is a `.whiteboard` file in the
Excalidraw format, reached through the user's files.

## Requirements

### Requirement: Four tools with honest hints

The provider SHALL publish `list` and `read` readOnly, and `create` and `add_elements` with no hint.

#### Scenario: Tool list and hints

- **WHEN** a user with the Whiteboard app enabled lists tools
- **THEN** the Whiteboard tools are `whiteboard_list`, `whiteboard_read`, `whiteboard_create` and `whiteboard_add_elements`
- **AND** their `[readOnly, destructive]` hints are `list [true, false]`, `read [true, false]`, `create [false, false]`, `add_elements [false, false]`

### Requirement: List boards

`whiteboard_list` SHALL return the user's `.whiteboard` files, most recently modified first, as `{path, size, modified}`, with `modified` ISO 8601 in the user's time zone.

#### Scenario: List boards

- **GIVEN** a board `Plans/sprint.whiteboard`
- **WHEN** the user calls `whiteboard_list`
- **THEN** `structuredContent.items` holds `Plans/sprint.whiteboard`

### Requirement: Read a board

`whiteboard_read` SHALL require `path` and return `{path, etag, modified, elements}`. Each element SHALL be `{id, type, x, y, width, height}`, plus `text` for text, `label` for a shape that holds a text, and `from` and `to` (element ids or `null`) for an arrow. Deleted elements, texts shown as a shape's label, and image data SHALL be left out.

#### Scenario: Labelled shapes and an arrow

- **GIVEN** a board with a rectangle labelled `Idea`, an ellipse, and an arrow bound from the rectangle to the ellipse
- **WHEN** the user calls `whiteboard_read`
- **THEN** `elements` holds the rectangle with `label` `Idea`, the ellipse, and the arrow with `from` the rectangle's id and `to` the ellipse's id
- **AND** no element of type `text` for the label

### Requirement: Board path errors

Every tool that takes `path` SHALL give `Not a whiteboard: /<path>` for a path that does not end in `.whiteboard`, `Not found: /<path>` for a missing board, `Not a readable board: /<path>` for a file that is not board JSON, and `Not permitted: /<path>` for a board the user may not access or change.

#### Scenario: Not a whiteboard

- **WHEN** a user calls `whiteboard_read` with path `notes.txt`
- **THEN** the client gets the tool error `Not a whiteboard: /notes.txt`

### Requirement: Element input

`whiteboard_create` and `whiteboard_add_elements` SHALL take `elements`, each `{type, id, x, y, width, height, text, from, to}`, with `type` one of `rectangle`, `ellipse`, `diamond`, `text` and `arrow`. A shape's `text` SHALL become its label, and a `text` element SHALL require `text`. An arrow SHALL require `from` and `to`, ids of shapes or texts on the board or in the same call, and be drawn from edge to edge along the line between their centres, bound at both ends.

#### Scenario: Arrow to an unknown element

- **WHEN** the user calls `whiteboard_add_elements` with an arrow to `nosuch`
- **THEN** the client gets the tool error `Unknown element: nosuch`
- **AND** the board is unchanged

### Requirement: Element ids

An arrow's unknown `from` or `to` id SHALL give `Unknown element: <id>`, and a given `id` already on the board or repeated in the call `Element id already used: <id>`. Elements without `id` SHALL get a new random one.

#### Scenario: Id clash

- **GIVEN** a board with an element `box`
- **WHEN** the user calls `whiteboard_add_elements` with a rectangle with id `box`
- **THEN** the client gets the tool error `Element id already used: box`

### Requirement: Create a board

`whiteboard_create` SHALL require `path` (ending in `.whiteboard`), take `elements`, refuse an existing path with `Already exists: /<path>`, write a board the Whiteboard app opens, and return `{path, etag, added}`, where `added` lists the new element ids.

#### Scenario: Create a board

- **WHEN** the user calls `whiteboard_create` with path `sketch.whiteboard` and a rectangle labelled `Start`
- **THEN** `whiteboard_read` of `sketch.whiteboard` holds a rectangle with `label` `Start`

### Requirement: Add elements safely

`whiteboard_add_elements` SHALL require `path`, `etag` (from `whiteboard_read`) and `elements`, append the new elements, and return `{path, etag, added}`. It SHALL keep every existing element and key as it was, except the `boundElements`, `version`, `versionNonce` and `updated` of a shape an arrow binds to.

#### Scenario: Unknown keys survive

- **GIVEN** a board whose `appState` is `{}` and whose element carries `customData`
- **WHEN** the user adds a rectangle
- **THEN** the file still has `appState` `{}` and that element's `customData`

### Requirement: Stale and recently saved boards

A different current ETag SHALL give `Board changed since it was read: /<path>`. A board modified less than five minutes ago SHALL give `Board was saved recently and may be open in a browser, which would erase the new elements: /<path>. Pass force to write anyway.` unless `force` is `true`.

#### Scenario: Stale ETag

- **GIVEN** a board read with ETag `e1` and changed since
- **WHEN** the user calls `whiteboard_add_elements` with etag `e1`
- **THEN** the client gets the tool error `Board changed since it was read: /<path>`

#### Scenario: Recently saved board

- **GIVEN** a board saved one minute ago
- **WHEN** the user calls `whiteboard_add_elements` with its current etag and no `force`
- **THEN** the client gets the tool error that starts `Board was saved recently`
- **AND** with `force` `true` the elements are added

### Requirement: Boards a share withholds

`whiteboard_read` and `whiteboard_add_elements` SHALL give `Not permitted: /<path>` for a board in a share whose content the user may not see, and `whiteboard_add_elements` SHALL then leave the board unchanged.

#### Scenario: Board in a share whose content the user may not see

- **GIVEN** the board `Shared/plan.whiteboard` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `whiteboard_read` or `whiteboard_add_elements` with path `Shared/plan.whiteboard`
- **THEN** the client gets the tool error `Not permitted: /Shared/plan.whiteboard`
- **AND** the board is unchanged

### Requirement: Element text length

The element `text` of `whiteboard_create` and `whiteboard_add_elements` SHALL have `maxLength` 4096.

#### Scenario: Text too long

- **WHEN** the user calls `whiteboard_add_elements` with one `text` element whose text has 4097 characters
- **THEN** the client gets the tool error `elements[0].text must be at most 4096 characters long`
- **AND** the board is unchanged

### Requirement: Element id length

The element `id`, `from` and `to` of `whiteboard_create` and `whiteboard_add_elements` SHALL have `maxLength` 255.

#### Scenario: Id too long

- **WHEN** the user calls `whiteboard_add_elements` with one rectangle whose `id` has 256 characters
- **THEN** the client gets the tool error `elements[0].id must be at most 255 characters long`
- **AND** the board is unchanged

#### Scenario: Arrow end too long

- **WHEN** the user calls `whiteboard_create` with one arrow whose `from` has 256 characters
- **THEN** the client gets the tool error `elements[0].from must be at most 255 characters long`
- **AND** no file is created
