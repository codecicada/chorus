<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Collectives\Service;

use OCA\Collectives\Db\Collective;

/**
 * Stub of the Collectives app (4.8.0), for unit tests only: the provider mocks it. Only what
 * Chorus uses, with the app's signatures.
 */
class CollectiveService {
	/**
	 * @return Collective[]
	 */
	public function getCollectives(string $userId): array {
		return [];
	}
}
