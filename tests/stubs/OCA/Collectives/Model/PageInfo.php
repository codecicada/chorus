<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Collectives\Model;

/**
 * Stub of the Collectives app (4.8.0), for unit tests only: the provider mocks it. Only what
 * Chorus uses, with the app's signatures.
 */
class PageInfo {
	public function getId(): int {
		return 0;
	}

	public function getLastUserId(): ?string {
		return null;
	}

	public function getLastUserDisplayName(): ?string {
		return null;
	}

	public function getEmoji(): ?string {
		return null;
	}

	public function getTitle(): string {
		return '';
	}

	public function getTimestamp(): int {
		return 0;
	}

	public function getSize(): int {
		return 0;
	}

	public function getParentId(): int {
		return 0;
	}
}
