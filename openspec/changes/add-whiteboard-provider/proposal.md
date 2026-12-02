# Proposal

- A bundled `whiteboard` provider: list the user's boards, read a board as a compact list of
  shapes, text and arrows, create a board, and add elements to one.
- Boards are Excalidraw JSON files, so the provider uses only the public `OCP\Files` API.
- Writes take the board's ETag from a read and refuse a board saved in the last five minutes
  unless forced: a browser that has the board open erases outside changes on its next save.

## Why

A whiteboard read as a raw file is hundreds of kilobytes of coordinates; clients could neither
read one usefully nor draw on one.

## What Changes

- `lib/Providers/Whiteboard/`, four tools; Whiteboard in the dev stack, CI and smoke.

## Non-goals

- No editing or deleting existing elements, no images, frames, styling or rendering a board as
  an image. No real-time collaboration: the provider never joins a live session.

## Capabilities

### New Capabilities

- `whiteboard-provider`: the four tools.

### Modified Capabilities

None.

## Impact

New `lib/Providers/Whiteboard/`, one line in `BundledProviders`, dev and CI setup, smoke test,
docs. No stubs: only `OCP` interfaces.
