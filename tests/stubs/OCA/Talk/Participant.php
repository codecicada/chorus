<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk;

use OCA\Talk\Model\Attendee;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Participant {
	public function getAttendee(): Attendee {
		return new Attendee();
	}

	public function hasModeratorPermissions(bool $guestModeratorAllowed = true): bool {
		return false;
	}

	public function getPermissions(): int {
		return 0;
	}
}
