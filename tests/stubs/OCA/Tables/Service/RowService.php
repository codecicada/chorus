<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Service;

use OCA\Tables\Db\Row2;
use OCA\Tables\Model\RowDataInput;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. Only what Chorus uses,
 * with the app's signatures.
 */
class RowService {
	public function findAllByTable(int $tableId, string $userId, ?int $limit = null, ?int $offset = null): array {
		return [];
	}

	public function findAllByView(int $viewId, string $userId, ?int $limit = null, ?int $offset = null): array {
		return [];
	}

	public function find(int $rowId): Row2 {
		return new Row2();
	}

	public function create(?int $tableId, ?int $viewId, RowDataInput|array $data, ?string $userId = null): Row2 {
		return new Row2();
	}

	public function updateSet(int $id, ?int $viewId, array $data, string $userId, ?int $tableId): Row2 {
		return new Row2();
	}

	public function delete(int $id, ?int $viewId, string $userId, ?int $tableId = null): Row2 {
		return new Row2();
	}

	public function isRowInViewPresent(int $rowId, int $viewId, string $userId): bool {
		return false;
	}
}
