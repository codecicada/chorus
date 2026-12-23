<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The text of a document, cut into parts. It counts all the text and keeps only the part the
 * client asked for, so a long document does not sit in memory.
 */
final class TextParts {
	/** Characters, not bytes, so a part never ends inside a UTF-8 character. */
	public const PART_CHARS = 100_000;
	public const MAX_PARTS = 100;
	public const MAX_CHARS = self::PART_CHARS * self::MAX_PARTS;
	/** No text of MAX_CHARS characters has more bytes than this. */
	public const MAX_BYTES = self::MAX_CHARS * 4;

	private readonly int $from;
	private readonly int $to;
	private int $chars = 0;
	private int $newlines = 0;
	private string $text = '';

	/**
	 * @param int $part from 1 to MAX_PARTS
	 */
	public function __construct(int $part) {
		$this->from = ($part - 1) * self::PART_CHARS;
		$this->to = $this->from + self::PART_CHARS;
	}

	/**
	 * Text on one line as a client reads it: line breaks and tabs inside it become spaces, because
	 * the readers use both to separate rows and cells.
	 */
	public static function inline(string $text): string {
		return strtr($text, "\t\r\n", '   ');
	}

	/**
	 * @throws DocumentException when the document has more than MAX_CHARS characters
	 */
	public function add(string $text): void {
		if ($text === '') {
			return;
		}
		if ($this->newlines > 0) {
			$newlines = str_repeat("\n", $this->newlines);
			$this->newlines = 0;
			$this->append($newlines);
		}
		$this->append($text);
	}

	/**
	 * Ends the line. Empty lines in a row become one, and the text neither starts nor ends with one.
	 */
	public function newline(): void {
		if ($this->chars > 0 && $this->newlines < 2) {
			$this->newlines++;
		}
	}

	/** Characters the document may still add. */
	public function remaining(): int {
		return self::MAX_CHARS - $this->chars;
	}

	/** How many parts the text has. An empty document has one empty part. */
	public function count(): int {
		return max(1, intdiv($this->chars + self::PART_CHARS - 1, self::PART_CHARS));
	}

	/** The part the client asked for. */
	public function text(): string {
		return $this->text;
	}

	private function append(string $text): void {
		$length = mb_strlen($text, 'UTF-8');
		if ($length > $this->remaining()) {
			throw self::tooMuch();
		}
		$start = $this->chars;
		$this->chars += $length;
		if ($this->chars <= $this->from || $start >= $this->to) {
			return;
		}
		if ($start >= $this->from && $this->chars <= $this->to) {
			$this->text .= $text;
			return;
		}
		$first = max(0, $this->from - $start);
		$this->text .= mb_substr($text, $first, $this->to - $start - $first, 'UTF-8');
	}

	public static function tooMuch(): DocumentException {
		return DocumentException::limit('characters of text', self::MAX_CHARS);
	}
}
