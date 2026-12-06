<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Service;

use OCA\News\Db\Feed;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class FeedServiceV2 {
	/**
	 * @return Feed[]
	 */
	public function findAllForUser(string $userId, array $params = []): array {
		return [];
	}

	/**
	 * @throws Exceptions\ServiceNotFoundException
	 */
	public function read(string $userId, int $id, ?int $maxItemID = null): int {
		return 0;
	}

	/**
	 * @throws ServiceConflictException the user has a feed with this URL
	 * @throws ServiceNotFoundException no feed at the URL
	 */
	public function create(string $userId, string $feedUrl, ?int $folderId = null, bool $full_text = false, ?string $title = null, ?string $user = null, ?string $password = null, bool $full_discover = true, ?string $httpLastModified = null): Feed {
		return new Feed();
	}

	public function fetch(Feed $feed): Feed {
		return $feed;
	}

	public function purgeDeleted(?string $userID, ?int $minTimestamp): void {
	}

	/**
	 * @throws ServiceNotFoundException not the user's feed
	 */
	public function find(string $userId, int $id): Feed {
		return new Feed();
	}

	/**
	 * @throws ServiceNotFoundException not the user's feed
	 */
	public function update(string $userId, Feed $entity): Feed {
		return $entity;
	}

	/**
	 * @throws ServiceNotFoundException not the user's feed
	 */
	public function delete(string $userId, int $id): Feed {
		return new Feed();
	}
}
