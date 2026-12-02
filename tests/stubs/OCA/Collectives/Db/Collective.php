<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Collectives\Db;

/**
 * Stub of the Collectives app (4.8.0), for unit tests only: the provider mocks it. Only what
 * Chorus uses, with the app's signatures.
 */
class Collective {
	public function getId(): int {
		return 0;
	}

	public function getName(): string {
		return '';
	}

	public function getEmoji(): ?string {
		return null;
	}

	public function canEdit(): bool {
		return false;
	}
}
