<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures (the real methods return an OCA\Deck\Db\Assignment).
 */
class AssignmentService {
	public function assignUser(int $cardId, string $userId, int $type = 0): object {
		return new \stdClass();
	}

	public function unassignUser(int $cardId, string $userId, int $type = 0): object {
		return new \stdClass();
	}
}
