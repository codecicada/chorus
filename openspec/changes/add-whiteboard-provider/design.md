# Design

## ADR 1: Where the provider plugs in

**Context.** `lib/Tools/BundledProviders.php` lists bundled providers by app id; Chorus builds a
provider only for users with that app enabled.

**Decision.** A bundled provider in `lib/Providers/Whiteboard/` under the app id `whiteboard`,
tools published as `whiteboard_<name>` (scenario "Tool list and hints").

**Consequences.** Only users with Whiteboard enabled see the tools. Grants are set on
`whiteboard`, apart from `files`: a user can hold `write` on boards and only `read` on files.

**Alternatives.** Folding the tools into the Files provider: grants could not tell boards from
other files.

## ADR 2: The file, not the app's API

**Context.** Whiteboard 2.1.2 stores a board as a `.whiteboard` file of Excalidraw JSON
(`elements`, `files`, `scrollToContent`; older files wrap them in `data`; a new board can be an
empty file), with the MIME type `application/vnd.excalidraw+json`. Its HTTP `PUT` replaces the
whole element list, takes no ETag and needs a JWT from its collaboration backend.

**Decision.** The provider reads and writes the file through `OCP\Files\IRootFolder`, finds
boards with `searchByMime()`, and compares `File::getEtag()` before `putContent()`. JSON is
decoded into objects, not arrays, so `{}` stays `{}` and every key the provider does not know
survives a write (scenario "Add elements safely").

**Consequences.** No app class is called: no stubs, and one code path for 2.x and 3.x files.
Elements written this way carry no `customData.creator`, as when the old MCP server wrote them.

**Alternatives.** Whiteboard's `PUT`: replaces elements wholesale and needs a JWT.

## ADR 3: The open board

**Context.** A browser that has a board open saves its whole scene and drops elements written
since it loaded, with no error; file versions keep them. No route tells whether a board is open.

**Decision.** `add_elements` requires the ETag of a read and refuses a board modified less than
five minutes ago unless `force` is set; the tool description tells the model to have the user
close the board (scenarios "Stale ETag", "Recently saved board").

**Consequences.** A board open but idle for longer is not caught; Nextcloud's file versions are
the way back. Joining the collaboration room was rejected for now.

**Alternatives.** Joining the socket.io room with the user's JWT: a new client and network path
for one provider.

## ADR 4: A compact read and a small element language

**Context.** A board is mostly coordinates, styling, seeds and embedded images. A text without
`width`, `height`, `fontSize` and `fontFamily` is invisible; a label is a text with
`containerId` named in its shape's `boundElements`; a bound arrow names both shapes, and both
shapes name it.

**Decision.** `read` returns shapes, texts and arrows with labels folded into their shape and arrow
ends as element ids. `create` and `add_elements` take `{type, id, x, y, width, height, text, from,
to}` and write complete Excalidraw elements: default styling, `seed`, `version` 1, random
`versionNonce`, `updated`, text size estimated from its lines (20 px font, 0.6 em per character,
1.25 line height), arrows from edge to edge along the line between the centres, 4 px out, with
bindings on both sides, since the browser does not re-route them until an end moves; a shape an
arrow binds to gets a higher `version` (scenarios "Labelled shapes and an arrow", "Create a
board").

**Consequences.** Text widths are estimates. Frames, images and styling are not exposed.

**Alternatives.** Raw Excalidraw elements in and out: too large and too easy to break.

## ADR 5: Hints

**Decision.** `list` and `read` readOnly; `create` and `add_elements` no hint: they add and
never remove.

**Consequences.** `write` on `whiteboard` can draw; nothing needs `delete` yet.
