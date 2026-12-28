<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

/**
 * What a logged call could do. Each kind has a limit of its own in the log (spec: tool-call-log,
 * "Limits per client"), so that many calls of one kind leave the entries of the others alone.
 */
enum CallKind: string {
	/** The provider of a write or delete tool was called. */
	case Change = 'change';
	/** The provider of a read-only tool was called. */
	case Read = 'read';
	/** No provider was called: no such tool, no grant for it, or arguments that break its schema. */
	case Rejected = 'rejected';

	/**
	 * How many entries of this kind the log keeps for each client of a user.
	 */
	public function limit(): int {
		return match ($this) {
			self::Change, self::Read => 10000,
			self::Rejected => 1000,
		};
	}
}
