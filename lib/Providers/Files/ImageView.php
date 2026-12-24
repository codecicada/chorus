<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files;

use OCA\Chorus\Provider\ToolResult;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IPreview;

/**
 * files_view_image: a scaled copy of an image, made by Nextcloud's previews. The original file is
 * never sent, however small it is.
 */
final class ImageView {
	/** Pixels on the longest side. */
	public const MAX_SIDE = 1568;
	/** Bytes of the image, before base64. */
	public const MAX_BYTES = 1048576;
	/**
	 * The sides to ask for until a preview fits. Nextcloud rounds a size up to a power of four
	 * (OC\Preview\Generator::calculateSize()), so 1568 gives a larger image its largest preview, up
	 * to 4096 pixels; 1024 and 256 are powers of four and give exactly that.
	 */
	private const SIDES = [self::MAX_SIDE, 1024, 256];

	/**
	 * @param string $path a normalized path in $home
	 * @throws NotFoundException when there is no such file
	 * @throws NotPermittedException when the user may not see its content
	 */
	public static function run(IPreview $previews, Folder $home, string $path): ToolResult {
		$file = $home->get($path);
		if (!$file instanceof File) {
			return ToolResult::error('Not a file: /' . $path);
		}
		FilesToolProvider::assertCanSeeContent($file);
		if (!$file->isReadable()) {
			throw new NotPermittedException('No read permission on ' . $file->getPath());
		}
		$mimetype = $file->getMimetype();
		// IPreview also renders text, PDF and video files, so the type is checked before it is asked.
		if (!str_starts_with($mimetype, 'image/')) {
			return ToolResult::error('Not an image: /' . $path . ' has the type ' . $mimetype . '. To read a text file, use files_read.');
		}
		return self::unavailable($previews, $file, $path) ?? self::preview($previews, $file, $path);
	}

	/**
	 * Why Nextcloud cannot make a preview of the file, or null when it can try. getPreview() itself
	 * gives the same NotFoundException for all of these and for a damaged file.
	 */
	private static function unavailable(IPreview $previews, File $file, string $path): ?ToolResult {
		if ($previews->getProviders() === []) {
			return ToolResult::error('Previews are turned off on this Nextcloud, so it cannot show images. An administrator can turn them on.');
		}
		if (!$previews->isMimeSupported($file->getMimetype())) {
			return ToolResult::error('This Nextcloud makes no previews of ' . $file->getMimetype() . ' files, so it cannot show /' . $path . '.');
		}
		if (!$previews->isAvailable($file)) {
			return ToolResult::error('No preview is available for /' . $path . '. Previews may be turned off for the storage it is on.');
		}
		return null;
	}

	private static function preview(IPreview $previews, File $file, string $path): ToolResult {
		try {
			foreach (self::SIDES as $side) {
				$preview = $previews->getPreview($file, $side, $side);
				if ($preview->getSize() > self::MAX_BYTES) {
					continue;
				}
				$data = $preview->getContent();
				// The bytes have the last word on type and size: a preview can have another type than
				// its file, and other dimensions than those asked for.
				$info = @getimagesizefromstring($data);
				if ($info === false || !in_array($info['mime'], ToolResult::IMAGE_TYPES, true)) {
					return ToolResult::error('The preview of /' . $path . ' is not a PNG, JPEG, WebP or GIF image, so it cannot be shown.');
				}
				if (max($info[0], $info[1]) <= self::MAX_SIDE && strlen($data) <= self::MAX_BYTES) {
					// A PNG photo compresses badly, so it can miss the limit at 1024 pixels and drop to 256.
					$caption = $side === 256 ? sprintf('This copy is only %d x %d pixels, because larger ones have more than %d bytes. Small details are lost.', $info[0], $info[1], self::MAX_BYTES) : '';
					return ToolResult::image($data, $info['mime'], $caption);
				}
			}
		} catch (NotFoundException|NotPermittedException|\InvalidArgumentException) {
			// The user may read the file, so NotPermittedException is about Nextcloud's preview storage.
			return ToolResult::error('Could not make a preview of /' . $path . '. The file may be damaged, or too large for Nextcloud to preview.');
		}
		return ToolResult::error(sprintf('Every preview of /%s is larger than %d pixels or %d bytes.', $path, self::MAX_SIDE, self::MAX_BYTES));
	}
}
