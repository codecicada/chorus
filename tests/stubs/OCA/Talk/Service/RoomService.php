<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Service;

use OCA\Talk\Room;
use OCA\Talk\Webinary;
use OCP\IUser;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class RoomService {
	public function validateLobbyTimer(Room $room): void {
	}

	public function createOneToOneConversation(IUser $actor, IUser $targetUser): Room {
		return new Room();
	}

	public function createConversation(
		int $type,
		string $name,
		?IUser $owner = null,
		string $objectType = '',
		string $objectId = '',
		string $password = '',
		int $readOnly = Room::READ_WRITE,
		int $listable = 0,
		int $messageExpiration = 0,
		int $lobbyState = Webinary::LOBBY_NONE,
		?int $lobbyTimer = null,
		int $sipEnabled = Webinary::SIP_DISABLED,
		int $permissions = 0,
		int $recordingConsent = 0,
		int $mentionPermissions = 0,
	): Room {
		return new Room();
	}
}
