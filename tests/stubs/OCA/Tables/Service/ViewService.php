<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Service;

use OCA\Tables\Db\Table;
use OCA\Tables\Db\View;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. Only what Chorus uses,
 * with the app's signatures.
 */
class ViewService {
	public function findAll(Table $table, ?string $userId = null): array {
		return [];
	}

	public function find(int $id, bool $skipEnhancement = false, ?string $userId = null): View {
		return new View();
	}

	public function findSharedViewsWithMe(?string $userId = null): array {
		return [];
	}
}
