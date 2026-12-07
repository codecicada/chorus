<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Service;

use OCA\Talk\Model\InvitationList;
use OCA\Talk\Room;
use OCP\IUser;

/**
 * Stub of Talk's invitation checks (Talk 24.0.8), for the unit tests only.
 */
class InvitationService {
	public function validateInvitations(array $participants, IUser $currentUser, ?Room $room = null): InvitationList {
		return new InvitationList();
	}
}
