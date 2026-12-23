<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The shared strings of an XLSX workbook. A workbook can hold millions, so they live in temporary
 * streams that PHP moves to disk past 2 MiB and removes when they close.
 */
final class SharedStrings {
	/** Two 32-bit numbers: where the string starts, and its length. */
	private const RECORD_BYTES = 8;

	/** @var resource */
	private $texts;
	/** @var resource */
	private $records;
	private int $count = 0;
	private int $bytes = 0;

	public function __construct() {
		$this->texts = self::stream();
		$this->records = self::stream();
	}

	/**
	 * @throws DocumentException
	 */
	public static function read(XmlCursor $xml): self {
		$strings = new self();
		$text = '';
		$inText = false;
		while ($xml->read()) {
			if ($xml->event === XmlCursor::TEXT) {
				if ($inText) {
					$text .= $xml->text();
					if (strlen($text) > TextParts::MAX_BYTES) {
						throw TextParts::tooMuch();
					}
				}
			} elseif ($xml->event === XmlCursor::START) {
				if ($xml->name === 'rPh') {
					// The reading aid above East Asian text, not the text.
					$xml->skip();
				} elseif ($xml->name === 't') {
					$inText = true;
				}
			} elseif ($xml->event === XmlCursor::END) {
				if ($xml->name === 't') {
					$inText = false;
				} elseif ($xml->name === 'si') {
					$strings->add($text);
					$text = '';
				}
			}
		}
		return $strings;
	}

	public function get(int $index): string {
		if ($index < 0 || $index >= $this->count) {
			return '';
		}
		fseek($this->records, $index * self::RECORD_BYTES);
		$record = unpack('Vstart/Vlength', (string)fread($this->records, self::RECORD_BYTES));
		if ($record === false || $record['length'] === 0) {
			return '';
		}
		fseek($this->texts, $record['start']);
		return (string)stream_get_contents($this->texts, $record['length']);
	}

	/**
	 * Trimmed here and not at each use: cells can point to one long blank string a million times.
	 */
	private function add(string $text): void {
		$text = trim(TextParts::inline($text), ' ');
		$length = strlen($text);
		if ($this->bytes + $length > TextParts::MAX_BYTES) {
			throw TextParts::tooMuch();
		}
		if (fwrite($this->texts, $text) !== $length || fwrite($this->records, pack('VV', $this->bytes, $length)) !== self::RECORD_BYTES) {
			throw new \RuntimeException('Could not write a temporary file');
		}
		$this->bytes += $length;
		$this->count++;
	}

	/** @return resource */
	private static function stream() {
		$stream = fopen('php://temp', 'w+b');
		if ($stream === false) {
			throw new \RuntimeException('Could not open a temporary stream');
		}
		return $stream;
	}
}
