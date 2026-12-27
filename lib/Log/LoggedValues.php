<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

/**
 * Cuts what the log stores to a safe form (spec: tool-call-log, "Target").
 */
final class LoggedValues {
	/** The most characters of one text. */
	public const MAX_TEXT = 200;
	/** The most entries of one list. */
	public const MAX_ITEMS = 10;

	private const CONTROL = '/[\p{Cc}\p{Zl}\p{Zp}]+/u';
	/** The marks that change the direction of text: with those, an entry could read as something else. */
	private const DIRECTION = '/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u';

	/**
	 * The named arguments that were given, as texts, integers, booleans and short lists of them.
	 * Anything else, such as null or an object, is left out.
	 *
	 * @param list<string> $names
	 * @param array<array-key, mixed> $arguments
	 * @return array<string, int|bool|string|list<int|bool|string>>
	 */
	public static function pick(array $names, array $arguments): array {
		$picked = [];
		foreach ($names as $name) {
			$value = $arguments[$name] ?? null;
			$value = is_array($value) ? self::items($value) : self::scalar($value);
			if ($value !== null) {
				$picked[$name] = $value;
			}
		}
		return $picked;
	}

	/**
	 * One line of valid UTF-8, cut by character, with "…" where something was cut off.
	 */
	public static function text(string $text): string {
		$text = trim((string)preg_replace([self::CONTROL, self::DIRECTION], [' ', ''], mb_scrub($text, 'UTF-8')));
		return mb_strlen($text, 'UTF-8') > self::MAX_TEXT ? mb_substr($text, 0, self::MAX_TEXT - 1, 'UTF-8') . '…' : $text;
	}

	/**
	 * @param array<array-key, mixed> $values
	 * @return list<int|bool|string>|null
	 */
	private static function items(array $values): ?array {
		if (!array_is_list($values)) {
			return null;
		}
		$items = [];
		foreach (array_slice($values, 0, self::MAX_ITEMS) as $value) {
			$item = self::scalar($value);
			if ($item !== null) {
				$items[] = $item;
			}
		}
		if (count($values) > self::MAX_ITEMS) {
			$items[] = '…';
		}
		return $items === [] ? null : $items;
	}

	private static function scalar(mixed $value): int|bool|string|null {
		if (is_float($value) && floor($value) === $value && abs($value) < 2 ** 53) {
			// JSON Schema counts 12.0 as an integer, so an id can arrive this way.
			return (int)$value;
		}
		return match (true) {
			is_int($value), is_bool($value) => $value,
			is_string($value) => self::text($value),
			default => null,
		};
	}
}
