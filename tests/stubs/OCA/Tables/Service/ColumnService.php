<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Service;

use OCA\Tables\Db\Table;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. Only what Chorus uses,
 * with the app's signatures.
 */
class ColumnService {
	public function findAllByTable(int $tableId, ?string $userId = null, ?Table $table = null): array {
		return [];
	}

	public function findAllByView(int $viewId, ?string $userId = null): array {
		return [];
	}
}
