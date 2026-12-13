<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Db;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses; Deck's Entity gives these getters by magic.
 */
class Stack implements \JsonSerializable {
	public function getId(): int {
		return 0;
	}

	public function getTitle(): string {
		return '';
	}

	public function getBoardId(): int {
		return 0;
	}

	public function getOrder(): int {
		return 0;
	}

	public function getDeletedAt(): int {
		return 0;
	}

	public function jsonSerialize(): array {
		return [];
	}
}
