<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * Checks the bytes of an XML file before libxml reads them, for what libxml handles too slowly to
 * let it start: a DOCTYPE, whose declarations it compares with each other, and an element with very
 * many attributes, where 40,000 take most of a minute.
 *
 * It works on UTF-8, so XmlCursor reads every file as UTF-8. An attribute value cannot hold "<", so
 * each "<" starts something new and no trick with quotes or comments hides a tag.
 */
final class MarkupGuard {
	/** Namespaces included. Real documents have some tens, on the top element. */
	public const MAX_ATTRIBUTES = 250;
	/** The shortest tag over the limit: each attribute takes at least five bytes, as in ' a=""'. */
	private const LONG_TAG_BYTES = self::MAX_ATTRIBUTES * 5;
	/** One more quoted value of the same tag, closed or not. */
	private const VALUE = '/\G[^"\'<>]*+(?:"[^"<]*+"?|\'[^\'<]*+\'?)/';
	private const DOCTYPE = '<!DOCTYPE';

	private bool $inTag = false;
	/** The quote that ends the attribute value it is in, or "". */
	private string $quote = '';
	private int $attributes = 0;
	/** The end of the last chunk, for a DOCTYPE cut in two. */
	private string $tail = '';

	/**
	 * @param string $chunk the next bytes of the file
	 * @throws DocumentException
	 */
	public function check(string $chunk): void {
		// Also refuses the word in a comment or CDATA. Text has it as "&lt;!DOCTYPE".
		if (str_contains($this->tail . $chunk, self::DOCTYPE)) {
			throw DocumentException::documentType();
		}
		$this->tail = substr($this->tail . $chunk, 1 - strlen(self::DOCTYPE));

		$first = strpos($chunk, '<');
		if ($first === false) {
			$this->follow($chunk);
			return;
		}
		$this->follow(substr($chunk, 0, $first));
		// Short tags cannot reach the limit, so only long ones and the last one, which may go on in
		// the next chunk, need a closer look.
		if (preg_match_all('/<[^<]{' . self::LONG_TAG_BYTES . ',}+/', $chunk, $long) !== 0) {
			foreach ($long[0] as $tag) {
				if (preg_match_all(self::VALUE, $tag, $values, PREG_PATTERN_ORDER, 1) > self::MAX_ATTRIBUTES) {
					throw self::tooMany();
				}
			}
		}
		$this->follow(substr($chunk, (int)strrpos($chunk, '<')));
	}

	/**
	 * Counts the quoted values of the tag it is in.
	 */
	private function follow(string $bytes): void {
		$length = strlen($bytes);
		for ($at = 0; $at < $length; $at++) {
			$at += strcspn($bytes, $this->quote !== '' ? $this->quote . '<' : ($this->inTag ? '"\'<>' : '<'), $at);
			if ($at >= $length) {
				return;
			}
			if ($bytes[$at] === '<') {
				$this->inTag = true;
				$this->quote = '';
				$this->attributes = 0;
			} elseif ($this->quote !== '') {
				$this->quote = '';
			} elseif ($bytes[$at] === '>') {
				$this->inTag = false;
			} else {
				$this->quote = $bytes[$at];
				if (++$this->attributes > self::MAX_ATTRIBUTES) {
					throw self::tooMany();
				}
			}
		}
	}

	private static function tooMany(): DocumentException {
		return DocumentException::limit('attributes on an element', self::MAX_ATTRIBUTES);
	}
}
