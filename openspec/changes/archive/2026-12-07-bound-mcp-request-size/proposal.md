# Proposal

- `/mcp` reads at most 8 MiB of request body; a larger body gets HTTP 413 `Request too large` before any parsing.
- `files_write` and Notes `content` accept at most 1048576 characters, the size the read tools return.
- Notes `title` and `category` accept at most 255 characters, Whiteboard element `text` at most 4096.

## Why

The endpoint reads and decodes the whole body, so one signed-in client can make PHP hold any amount of memory. Write tools take content longer than their read tools return.

## Non-goals

- PHP and web server limits (`post_max_size`, proxy limits): they stay the operator's.
- Output bounds of list and read tools (a separate change).
- Collectives `content`, already capped at 2 MiB.

## Impact

Clients that send more than 8 MiB, or longer inputs than these limits, get an error instead of a write. No contract change.
