# Proposal

- `files_view_image` returns a scaled copy of an image file, which the model can see.
- `ToolResult::image()` lets any provider return an image.
- Provider contract 0.8.0, additive: existing providers keep working unchanged.

## Why

Many MCP clients can look at images, but a Chorus result can hold only text.

## Non-goals

- Images inside text results, such as those in notes, messages or documents.
- Previews of PDF, video or office files.
- Sending an original file, or choosing the size.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `provider-contract`: image results, contract 0.8.0.
- `files-provider`: the `files_view_image` tool.

## Impact

`lib/Provider/ToolResult.php`, `lib/Provider/Contract.php`, `lib/Providers/Files/`, smoke, docs.
Nextcloud caches the previews this tool asks for, as it does for the Files app.
