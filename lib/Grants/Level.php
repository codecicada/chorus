<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCA\Chorus\Provider\ToolDefinition;

/**
 * A grant level. Each level includes the ones below it: none < read < write < delete.
 */
enum Level: string {
	case None = 'none';
	case Read = 'read';
	case Write = 'write';
	case Delete = 'delete';

	/** The levels a user can cap a client at (specs: oauth, "Cap on a client"; app-clients). */
	public const CAPS = [self::Read, self::Write, self::Delete];

	/**
	 * The level a tool needs, from its hints. readOnly overrides destructive, as for annotations.
	 */
	public static function forTool(ToolDefinition $tool): self {
		if ($tool->readOnly) {
			return self::Read;
		}
		return $tool->destructive ? self::Delete : self::Write;
	}

	/**
	 * A client's cap as stored. Null is no cap. A value that is not a level allows nothing, so it
	 * never reads as no cap.
	 */
	public static function storedCap(?string $value): ?self {
		return $value === null ? null : (self::tryFrom($value) ?? self::None);
	}

	/**
	 * A client's cap as a user sent it. It throws rather than return null, which would mean no cap.
	 *
	 * @throws InvalidGrantInputException
	 */
	public static function chosenCap(mixed $value): self {
		$level = is_string($value) ? self::tryFrom($value) : null;
		if ($level === null || !in_array($level, self::CAPS, true)) {
			throw new InvalidGrantInputException('The level must be read, write or delete');
		}
		return $level;
	}

	/**
	 * The lowest of several caps, null when none of them is one.
	 */
	public static function lowestCap(?self ...$caps): ?self {
		$lowest = null;
		foreach ($caps as $cap) {
			if ($cap !== null && ($lowest === null || $lowest->allows($cap))) {
				$lowest = $cap;
			}
		}
		return $lowest;
	}

	public function allows(self $required): bool {
		return $this->rank() >= $required->rank();
	}

	public function rank(): int {
		return match ($this) {
			self::None => 0,
			self::Read => 1,
			self::Write => 2,
			self::Delete => 3,
		};
	}
}
