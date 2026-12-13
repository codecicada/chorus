<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCA\Deck\Db\Stack;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures (the same in 1.19.3).
 */
class StackService {
	/**
	 * @return list<\JsonSerializable> stacks whose jsonSerialize() holds 'cards' => list<Card>
	 */
	public function findAll(int $boardId, int $since = -1): array {
		return [];
	}

	public function find(int $stackId): Stack {
		return new Stack();
	}

	public function create(string $title, int $boardId, int $order): Stack {
		return new Stack();
	}

	public function update(int $id, string $title, int $boardId, int $order, ?int $deletedAt): Stack {
		return new Stack();
	}

	/**
	 * @return array<int, Stack> the board's stacks, keyed by their new order
	 */
	public function reorder(int $id, int $order): array {
		return [];
	}

	public function delete(int $id): Stack {
		return new Stack();
	}
}
