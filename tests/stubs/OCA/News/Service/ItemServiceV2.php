<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Service;

use OCA\News\Db\Item;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class ItemServiceV2 {
	/**
	 * @throws Exceptions\ServiceNotFoundException
	 */
	public function find(string $userId, int $id): Item {
		return new Item();
	}

	public function read(string $userId, int $id, bool $read): Item {
		return new Item();
	}

	public function star(string $userId, int $id, bool $starred): Item {
		return new Item();
	}

	public function readAll(string $userId, int $maxItemId): int {
		return 0;
	}

	/**
	 * @throws Exceptions\ServiceNotFoundException when the user has no item
	 */
	public function newest(string $userId): Item {
		return new Item();
	}

	/**
	 * @return Item[]
	 */
	public function findAllInFeedWithFilters(string $userId, int $feedId, int $limit, int $offset, bool $hideRead, bool $oldestFirst, array $search = []): array {
		return [];
	}

	/**
	 * @return Item[]
	 */
	public function findAllInFolderWithFilters(string $userId, ?int $folderId, int $limit, int $offset, bool $hideRead, bool $oldestFirst, array $search = []): array {
		return [];
	}

	/**
	 * @return Item[]
	 */
	public function findAllWithFilters(string $userId, int $type, int $limit, int $offset, bool $oldestFirst, array $search = [], int $id = 0): array {
		return [];
	}
}
