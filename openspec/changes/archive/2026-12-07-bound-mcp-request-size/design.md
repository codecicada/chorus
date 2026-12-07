# Design

## Context

`McpController::serve` passes `file_get_contents('php://input')` to `json_decode` whole. A signed-in client can send any body that PHP accepts, and Chorus holds it and its decoded array in memory. The write tools then pass `content` on unchecked: `files_write` and the Notes writes take any length, while `files_read` and `notes_read` refuse more than 1 MiB. `SchemaValidator` already enforces `maxLength`, counting characters with `mb_strlen`, and `ToolRegistry` returns its message as a tool error.

## Decision

- The seam is `McpController::serve`, after sign-in and the Origin check and before `json_decode` (mcp-endpoint "Request size"). It opens `php://input` and reads at most 8388608 + 1 bytes with `stream_get_contents`. More than 8388608 bytes gives HTTP 413 with the JSON-RPC error `-32600` `Request too large` and `id` null, through the existing `jsonRpcError`.
- The size check runs after sign-in, so an unauthenticated request still gets 401, and after the Origin check, so a foreign page still gets 403 whatever it sends.
- 8 MiB is four times the largest input a tool takes, a Collectives page of 2 MiB characters, which leaves room for multibyte and escaped text. A body over the cap is refused, never truncated and parsed.
- Input bounds are schema `maxLength`, no new code: `files_write.content` and Notes `content` 1048576, the read limit, so writes stay in line with what the read tools return (files-provider "files_write", notes-provider "Create a note" and "Update a note"); Notes `title` and `category` 255, the file name limit; Whiteboard element `text` 4096 (whiteboard-provider "Element text length").

## Consequences

- Chorus never reads more than 8 MiB + 1 byte of a body into memory. Nextcloud reads the body itself only when code asks the request for its parameters, which Chorus does not do on this route. PHP's `post_max_size` and the web server may refuse a smaller body first, with their own answer; the spec covers only what Chorus does.
- `maxLength` counts characters, so 1048576 characters of multibyte text can exceed 1 MiB on disk; `files_read` and `notes_read` then refuse it. The bound still caps memory per call.
- A value at its `maxLength` with every character escaped as `\uXXXX` can exceed 8 MiB on the wire and get 413 instead of a tool error.
- The limits appear in `tools/list`, so clients can see them before calling.

## Alternatives

- Check `Content-Length`: a chunked body has none, and the header can lie.
- Limit only in PHP or the web server: not in Chorus's control, and nothing tells the client in JSON-RPC.
- Byte limits in the providers: duplicates `SchemaValidator`, and the limit would not be published.
