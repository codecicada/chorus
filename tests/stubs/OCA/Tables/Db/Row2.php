<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Db;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. Only what Chorus uses,
 * with the app's signatures.
 */
class Row2 {
	public function getId(): ?int {
		return null;
	}

	public function getTableId(): ?int {
		return null;
	}

	public function getCreatedBy(): ?string {
		return null;
	}

	public function getCreatedAt(): ?string {
		return null;
	}

	public function getLastEditBy(): ?string {
		return null;
	}

	public function getLastEditAt(): ?string {
		return null;
	}

	public function getData(): ?array {
		return [];
	}
}
