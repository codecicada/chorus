<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\RoomPresets;

/**
 * Stub of Talk's admin-forced settings for new conversations (Talk 24.0.8), for the unit tests only.
 */
class Forced {
	public function forceParameter(Parameter $parameter, int $input): int {
		return $input;
	}

	public function getForcedParameter(Parameter $parameter): ?int {
		return null;
	}
}
