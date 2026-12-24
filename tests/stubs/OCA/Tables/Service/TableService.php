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
class TableService {
	public function findAll(?string $userId = null, bool $skipTableEnhancement = false, bool $skipSharedTables = false, bool $createTutorial = true): array {
		return [];
	}

	public function find(int $id, bool $skipTableEnhancement = false, ?string $userId = null): Table {
		return new Table();
	}
}
