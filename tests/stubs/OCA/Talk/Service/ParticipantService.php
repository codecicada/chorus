<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Service;

use OCA\Talk\Model\InvitationList;
use OCA\Talk\Participant;
use OCA\Talk\Room;
use OCP\IUser;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class ParticipantService {
	/**
	 * @throws \OCA\Talk\Exceptions\ParticipantNotFoundException
	 */
	public function getParticipant(Room $room, ?string $userId, $sessionId = null): Participant {
		return new Participant();
	}

	public function updateLastReadMessage(Participant $participant, int $lastReadMessage): void {
	}

	public function addInvitationList(Room $room, InvitationList $invitationList, ?IUser $addedBy = null): void {
	}

	public function ensureOneToOneRoomIsFilled(Room $room, ?string $enforceUserId = null): void {
	}
}
