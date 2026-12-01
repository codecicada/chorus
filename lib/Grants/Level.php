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

	/**
	 * The level a tool needs, from its hints. readOnly overrides destructive, as for annotations.
	 */
	public static function forTool(ToolDefinition $tool): self {
		if ($tool->readOnly) {
			return self::Read;
		}
		return $tool->destructive ? self::Delete : self::Write;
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
