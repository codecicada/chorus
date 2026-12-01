<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class StackService {
	/**
	 * @return list<\JsonSerializable> stacks whose jsonSerialize() holds 'cards' => list<Card>
	 */
	public function findAll(int $boardId, int $since = -1): array {
		return [];
	}
}
