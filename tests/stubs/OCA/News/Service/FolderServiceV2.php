<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Service;

use OCA\News\Db\Folder;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class FolderServiceV2 {
	/**
	 * @return Folder[]
	 */
	public function findAllForUser(string $userId, array $params = []): array {
		return [];
	}

	/**
	 * @throws Exceptions\ServiceNotFoundException
	 */
	public function read(string $userId, int $id, ?int $newestItemId = null): int {
		return 0;
	}
}
