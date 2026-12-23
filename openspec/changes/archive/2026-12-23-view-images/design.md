# Design

## Context

A `ToolResult` holds one text block, and `ToolRegistry` adds the untrusted notice after it with
`withNotice()`. MCP also has image blocks: `type: image`, base64 `data` and `mimeType`.

`OCP\IPreview` on Nextcloud 34.0.6 and 35.0.3:

- It renders text, PDF and video files as well as images, by the file's type.
- `getPreview()` throws the same `NotFoundException` when previews are off, when no provider handles
  the type and when the file is damaged. `getProviders()` is empty only when there is nothing to
  preview with, and `isMimeSupported()` and `isAvailable()` tell the other cases apart.
- It rounds a requested size up to a power of four (64, 256, 1024, 4096) and never enlarges. A
  request for 1568 on a 4000-pixel image gives 4000 pixels, not 1568.
- A preview can have another type than its file: a BMP gives a PNG.
- It does not check a share's download permission; the preview controller does.

## Decision

Seam: `lib/Provider/ToolResult.php` and `FilesToolProvider` in `lib/Providers/Files/`.

- `ToolResult::image(string $data, string $mimeType, string $caption = '')` takes raw bytes and encodes them itself. It
  throws `\InvalidArgumentException` for a type outside `ToolResult::IMAGE_TYPES` (PNG, JPEG, WebP,
  GIF) or for no bytes: a mistake in the provider, not in the client's arguments. The caption
  is for what the model must know to read the image; `files_view_image` uses it only when nothing over
  256 pixels fits. `ToolResult` holds its content blocks, so `withNotice()`, `ToolRegistry` and
  `McpServer` treat an image as they treat text.
- One new class, `lib/Providers/Files/ImageView.php`, for the scenario "A large image is scaled
  down". It checks the share, the file's type and the three reasons for no preview, then asks for
  1568, 1024 and 256 pixels until a preview is at most 1568 pixels and 1048576 bytes. It reads type
  and dimensions from the preview's bytes.
- The limits: 1568 pixels is about what vision models use before they scale an image down
  themselves. 1 MiB is before base64, the limit `files_read` has.
- One new dependency, `OCP\IPreview` in the constructor, for the same scenario.
- `assertCanSeeContent()` becomes public, so both read tools share one check.

## Consequences

- An image over 1568 pixels arrives at 1024 pixels. A PNG photo, which compresses badly, can be over
  1 MiB at 1024 pixels and arrives at 256, with a caption that says so.
- No image is decoded in Chorus; Nextcloud's own memory and file size limits apply.
- An animated GIF is shown as a still image.
- SVG and HEIC need a preview provider that Nextcloud leaves off by default.

## Alternatives

- Resize to exactly 1568 with `OCP\Image`: sharper, but decodes up to 4096 pixels again on each call.
- Send small originals as they are: no loss, but it sends metadata such as GPS positions, and files
  no decoder has checked.
- An MCP resource link: the contract has no resources, and clients would need another sign-in.
- Re-encode a PNG photo as JPEG to keep 1024 pixels: a better picture, but Chorus would decode images
  and flatten transparency itself. Worth its own change if 256 pixels proves too small in use.
- No caption: a model would describe a 256-pixel copy as if it were the picture.
