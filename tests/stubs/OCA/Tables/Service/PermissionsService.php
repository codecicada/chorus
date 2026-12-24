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
class PermissionsService {
	public function canManageTable(Table $table, ?string $userId = null): bool {
		return false;
	}

	public function canReadColumnsByViewId(int $viewId, ?string $userId = null): bool {
		return false;
	}

	public function canReadColumnsByTableId(int $tableId, ?string $userId = null): bool {
		return false;
	}

	public function canReadRowsByElementId(int $elementId, string $nodeType, ?string $userId = null): bool {
		return false;
	}

	public function canCreateRows($element, string $nodeType = 'view', ?string $userId = null): bool {
		return false;
	}

	public function canUpdateRowsByViewId(int $viewId, ?string $userId = null): bool {
		return false;
	}

	public function canUpdateRowsByTableId(int $tableId, ?string $userId = null): bool {
		return false;
	}

	public function canDeleteRowsByViewId(int $viewId, ?string $userId = null): bool {
		return false;
	}

	public function canDeleteRowsByTableId(?int $tableId = null, ?string $userId = null): bool {
		return false;
	}
}
