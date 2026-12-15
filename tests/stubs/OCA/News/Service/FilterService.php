<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Service;

use OCA\News\Db\Filter;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures (insert, update and delete come from News's Service, which
 * declares them for any Entity).
 */
class FilterService {
	public function findByFeedId(string $userId, int $feedId): ?Filter {
		return null;
	}

	/**
	 * @return array{titleKeywords: string, bodyKeywords: string, urlKeywords: string}
	 * @throws Exceptions\ServiceValidationException a field has too many or too long keywords
	 */
	public function sanitizeAndValidateFilterKeywords(?string $titleKeywords, ?string $bodyKeywords, ?string $urlKeywords): array {
		return ['titleKeywords' => '', 'bodyKeywords' => '', 'urlKeywords' => ''];
	}

	public function insert(Filter $entity): Filter {
		return $entity;
	}

	/**
	 * @throws Exceptions\ServiceNotFoundException
	 */
	public function update(string $userId, Filter $entity): Filter {
		return $entity;
	}

	/**
	 * @throws Exceptions\ServiceNotFoundException
	 */
	public function delete(string $userId, int $id): Filter {
		return new Filter();
	}

	/**
	 * Flags and marks read the feed's items that match its filter; returns how many it marked.
	 */
	public function clearAndReapplyFilter(string $userId, int $feedId): int {
		return 0;
	}
}
