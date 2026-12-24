<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\ITempManager;

/**
 * files_read_document: the text of an Office document, one part at a time. The type comes from the
 * file's content, never from its name.
 *
 * A new format adds a reader beside OfficeOpenXml and OpenDocument, and its first bytes to extract().
 */
final class DocumentReader {
	public const MAX_FILE_BYTES = 20_971_520;
	private const ZIP = "PK\x03\x04";
	/** The container of the old binary formats, and of an OOXML document with a password. */
	private const COMPOUND_FILE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
	/** The name of the stream that holds an OOXML document with a password, as UTF-16LE. */
	private const ENCRYPTED_PACKAGE = "E\0n\0c\0r\0y\0p\0t\0e\0d\0P\0a\0c\0k\0a\0g\0e\0";

	public function __construct(
		private readonly ITempManager $tempManager,
	) {
	}

	/**
	 * @param string $path normalized, relative to $home
	 * @param array<string, mixed> $arguments
	 * @throws NotFoundException
	 * @throws NotPermittedException
	 * @throws GenericFileException
	 */
	public function read(Folder $home, string $path, array $arguments): ToolResult {
		$part = $arguments['part'] ?? 1;
		if (!is_int($part) || $part < 1 || $part > TextParts::MAX_PARTS) {
			throw new InvalidToolArgumentException('part must be an integer from 1 to ' . TextParts::MAX_PARTS);
		}
		$file = $home->get($path);
		if (!$file instanceof File) {
			return ToolResult::error('Not a file: /' . $path);
		}
		FilesToolProvider::assertCanSeeContent($file);
		$out = new TextParts($part);
		// Set, not assumed: with internal errors on, libxml keeps every error of a file in memory.
		$internalErrors = libxml_use_internal_errors(false);
		$archive = $scratch = null;
		try {
			$archive = $this->temporaryFile();
			$scratch = $this->temporaryFile();
			self::copy($file, $archive);
			$type = self::extract($archive, $scratch, $out);
		} catch (DocumentException $e) {
			return ToolResult::error($e->getMessage() . ': /' . $path);
		} finally {
			libxml_use_internal_errors($internalErrors);
			foreach ([$archive, $scratch] as $temporary) {
				if ($temporary !== null) {
					@unlink($temporary);
				}
			}
		}
		if ($part > $out->count()) {
			return ToolResult::error(sprintf('There is no part %d. The document has %d: /%s', $part, $out->count(), $path));
		}
		return ToolResult::data([
			'path' => '/' . $path,
			'type' => $type,
			'part' => $part,
			'parts' => $out->count(),
			'text' => $out->text(),
		]);
	}

	/**
	 * @return string the type, such as "docx"
	 * @throws DocumentException
	 */
	private static function extract(string $archive, string $scratch, TextParts $out): string {
		$start = (string)file_get_contents($archive, length: strlen(self::COMPOUND_FILE));
		if ($start === self::COMPOUND_FILE) {
			throw str_contains((string)file_get_contents($archive), self::ENCRYPTED_PACKAGE) ? DocumentException::encrypted() : DocumentException::oldFormat();
		}
		if (!str_starts_with($start, self::ZIP)) {
			throw DocumentException::unsupported();
		}
		$package = new Package($archive, $scratch);
		return $package->has('mimetype') ? OpenDocument::read($package, $out) : OfficeOpenXml::read($package, $out);
	}

	/**
	 * Copies the file through a stream, at most MAX_FILE_BYTES + 1 bytes of it. The cached size can
	 * be stale, for example on external storage, so only the bytes that arrive count.
	 *
	 * @throws DocumentException
	 * @throws GenericFileException
	 */
	private static function copy(File $file, string $archive): void {
		$in = $file->fopen('rb');
		if ($in === false) {
			throw new GenericFileException('Could not open ' . $file->getPath());
		}
		try {
			$out = fopen($archive, 'wb');
			if ($out === false) {
				throw new \RuntimeException('Could not write a temporary file');
			}
			$copied = stream_copy_to_stream($in, $out, self::MAX_FILE_BYTES + 1);
			fclose($out);
		} finally {
			fclose($in);
		}
		if ($copied === false) {
			throw new GenericFileException('Could not read ' . $file->getPath());
		}
		if ($copied > self::MAX_FILE_BYTES) {
			throw DocumentException::limit('bytes', self::MAX_FILE_BYTES);
		}
	}

	private function temporaryFile(): string {
		$file = $this->tempManager->getTemporaryFile();
		if ($file === false) {
			throw new \RuntimeException('Could not create a temporary file');
		}
		return $file;
	}
}
