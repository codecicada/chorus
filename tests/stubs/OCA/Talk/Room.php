<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Room {
	public const TYPE_UNKNOWN = -1;
	public const TYPE_ONE_TO_ONE = 1;
	public const TYPE_GROUP = 2;
	public const TYPE_PUBLIC = 3;
	public const TYPE_CHANGELOG = 4;
	public const TYPE_ONE_TO_ONE_FORMER = 5;
	public const TYPE_NOTE_TO_SELF = 6;

	public const READ_WRITE = 0;
	public const READ_ONLY = 1;

	public function getId(): int {
		return 0;
	}

	public function getType(): int {
		return self::TYPE_GROUP;
	}

	public function getReadOnly(): int {
		return self::READ_WRITE;
	}

	public function getLobbyState(): int {
		return 0;
	}

	public function getToken(): string {
		return '';
	}

	public function getDisplayName(string $userId, bool $forceName = false): string {
		return '';
	}

	public function getLastActivity(): ?\DateTime {
		return null;
	}

	public function getLastMessageId(): int {
		return 0;
	}

	public function isFederatedConversation(): bool {
		return false;
	}
}
