<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Db;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. The app answers most getters through __call. Only what Chorus uses,
 * with the app's signatures.
 */
class Table {
	public function getId(): int {
		return 0;
	}

	public function getTitle(): string {
		return '';
	}

	public function getEmoji(): ?string {
		return null;
	}

	public function getDescription(): ?string {
		return null;
	}

	public function getOwnership(): ?string {
		return null;
	}

	public function getArchived(): ?bool {
		return null;
	}

	public function isFederated(): bool {
		return false;
	}
}
