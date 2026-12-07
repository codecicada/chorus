<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Model;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Attendee {
	public const ACTOR_USERS = 'users';
	public const PERMISSIONS_LOBBY_IGNORE = 8;
	public const PERMISSIONS_CHAT = 128;
	public const PERMISSIONS_REACT = 256;

	public function getActorType(): string {
		return self::ACTOR_USERS;
	}

	public function getActorId(): string {
		return '';
	}

	public function getDisplayName(): string {
		return '';
	}

	public function getLastReadMessage(): int {
		return 0;
	}

	public function getLastMentionMessage(): int {
		return 0;
	}
}
