<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The ZIP file that an OOXML or OpenDocument document is. It unpacks one entry at a time to a
 * temporary file, and stops at a limit on the bytes that come out: the size a ZIP declares for an
 * entry can be false.
 */
final class Package {
	public const MAX_ENTRIES = 10_000;
	/** Over all the entries the reader opens. Entries it never opens, such as images, do not count. */
	public const MAX_UNPACKED_BYTES = 104_857_600;
	/**
	 * Elements, comments and the like, over all the entries too. It bounds the time: 100 MiB of empty
	 * cells packs into 100 KiB and takes over a minute to read. A sheet of short values reaches
	 * TextParts::MAX_CHARS near it.
	 */
	public const MAX_NODES = 3_000_000;
	/** For an entry read into memory. A manifest with MAX_ENTRIES lines is well under it. */
	public const MAX_STRING_BYTES = 4_194_304;
	private const CHUNK_BYTES = 65_536;

	private readonly \ZipArchive $zip;
	private int $unpacked = 0;
	private int $nodes = 0;
	private ?XmlCursor $cursor = null;
	/** @var ?array<array-key, int> the index of each entry by its name in lower case, from the first use on */
	private ?array $names = null;

	/**
	 * @param string $archive the document
	 * @param string $scratch a temporary file to unpack each entry into
	 * @throws DocumentException
	 */
	public function __construct(string $archive, private readonly string $scratch) {
		$this->zip = new \ZipArchive();
		if ($this->zip->open($archive, \ZipArchive::RDONLY) !== true) {
			throw DocumentException::damaged();
		}
		if ($this->zip->numFiles > self::MAX_ENTRIES) {
			throw DocumentException::limit('ZIP entries', self::MAX_ENTRIES);
		}
	}

	public function has(string $name): bool {
		return $this->index($name) !== null;
	}

	/**
	 * A cursor over an XML entry. It reads the one temporary file, so finish with it before asking
	 * for the next.
	 *
	 * @throws DocumentException
	 */
	public function xml(string $name): XmlCursor {
		$out = fopen($this->scratch, 'wb');
		if ($out === false) {
			throw new \RuntimeException('Could not write a temporary file');
		}
		$guard = new MarkupGuard();
		try {
			$this->unpack($name, static function (string $chunk) use ($out, $guard): void {
				$guard->check($chunk);
				if (fwrite($out, $chunk) !== strlen($chunk)) {
					throw new \RuntimeException('Could not write a temporary file');
				}
			});
		} finally {
			fclose($out);
		}
		$this->nodes += $this->cursor->nodes ?? 0;
		return $this->cursor = new XmlCursor($this->scratch, self::MAX_NODES - $this->nodes);
	}

	/**
	 * An entry as a string, for a file that is small in every real document.
	 *
	 * @throws DocumentException
	 */
	public function string(string $name): string {
		$content = '';
		$this->unpack($name, static function (string $chunk) use (&$content, $name): void {
			$content .= $chunk;
			if (strlen($content) > self::MAX_STRING_BYTES) {
				throw DocumentException::limit('bytes in ' . $name, self::MAX_STRING_BYTES);
			}
		});
		return $content;
	}

	/**
	 * The parts that an OOXML part points to, by relationship id. Links out of the document are
	 * left out and never followed.
	 *
	 * @param string $part "" for the package itself
	 * @return array<string, array{type: string, target: string}> type is the last segment of its URI
	 * @throws DocumentException
	 */
	public function relationships(string $part): array {
		$slash = strrpos($part, '/');
		$folder = $slash === false ? '' : substr($part, 0, $slash + 1);
		$file = $folder . '_rels/' . substr($part, strlen($folder)) . '.rels';
		if (!$this->has($file)) {
			return [];
		}
		$relationships = [];
		$xml = $this->xml($file);
		while ($xml->read()) {
			if ($xml->event !== XmlCursor::START || $xml->name !== 'Relationship' || $xml->attribute('TargetMode') === 'External') {
				continue;
			}
			if (count($relationships) >= self::MAX_ENTRIES) {
				throw DocumentException::limit('relationships', self::MAX_ENTRIES);
			}
			$type = (string)$xml->attribute('Type');
			$relationships[(string)$xml->attribute('Id')] = [
				'type' => substr($type, (int)strrpos($type, '/') + 1),
				'target' => self::resolve($folder, (string)$xml->attribute('Target')),
			];
		}
		return $relationships;
	}

	/**
	 * A target as the name of a ZIP entry: "/xl/a.xml" from the top, "a.xml" or "../a.xml" from $folder.
	 */
	private static function resolve(string $folder, string $target): string {
		$segments = [];
		foreach (explode('/', str_starts_with($target, '/') ? $target : $folder . $target) as $segment) {
			if ($segment === '..') {
				array_pop($segments);
			} elseif ($segment !== '' && $segment !== '.') {
				$segments[] = $segment;
			}
		}
		return implode('/', $segments);
	}

	private function index(string $name): ?int {
		$index = $this->zip->locateName($name);
		if ($index === false) {
			// OOXML compares part names without case. FL_NOCASE goes through all entries on every call.
			$this->names ??= $this->names();
			$index = $this->names[strtolower($name)] ?? false;
		}
		return $index === false ? null : $index;
	}

	/**
	 * @return array<array-key, int> of two names that differ in case only, the first counts
	 */
	private function names(): array {
		$names = [];
		for ($index = 0; $index < $this->zip->numFiles; $index++) {
			$name = $this->zip->getNameIndex($index);
			if ($name !== false) {
				$names[strtolower($name)] ??= $index;
			}
		}
		return $names;
	}

	/**
	 * @param \Closure(string): void $write
	 * @throws DocumentException
	 */
	private function unpack(string $name, \Closure $write): void {
		$index = $this->index($name);
		$stat = $index === null ? false : $this->zip->statIndex($index);
		if ($index === null || $stat === false) {
			throw DocumentException::damaged();
		}
		if ($stat['encryption_method'] !== \ZipArchive::EM_NONE) {
			throw DocumentException::encrypted();
		}
		// @: a damaged entry gives PHP warnings; the checks below report it.
		$in = @$this->zip->getStreamIndex($index);
		if ($in === false) {
			throw DocumentException::damaged();
		}
		$checksum = hash_init('crc32b');
		try {
			while (!feof($in)) {
				// Not fread(), which gives 8 KiB at a time here. MarkupGuard is faster on whole chunks.
				$chunk = @stream_get_contents($in, self::CHUNK_BYTES);
				if ($chunk === false || $chunk === '') {
					break;
				}
				$this->unpacked += strlen($chunk);
				if ($this->unpacked > self::MAX_UNPACKED_BYTES) {
					throw DocumentException::limit('unpacked bytes', self::MAX_UNPACKED_BYTES);
				}
				hash_update($checksum, $chunk);
				$write($chunk);
			}
		} finally {
			fclose($in);
		}
		// PHP's ZIP stream ends early, or not at all, on bad data and does not say so.
		if (hash_final($checksum) !== sprintf('%08x', $stat['crc'])) {
			throw DocumentException::damaged();
		}
	}
}
