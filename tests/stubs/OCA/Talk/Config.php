<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk;

use OCP\IUser;

/**
 * Stub of Talk's settings (Talk 24.0.8), for the unit tests only.
 */
class Config {
	public function isNotAllowedToCreateConversations(IUser $user): bool {
		return false;
	}

	public function isSIPConfigured(): bool {
		return false;
	}

	public function canUserEnableSIP(IUser $user): bool {
		return false;
	}
}
