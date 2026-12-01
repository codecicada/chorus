<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCA\Deck\Db\Card;
use OCA\Deck\Model\OptionalNullableValue;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class CardService {
	public function find(int $cardId): Card {
		return new Card();
	}

	public function create(string $title, int $stackId, string $type, int $order, string $owner, string $description = '', $duedate = null, $startdate = null, ?string $color = null): Card {
		return new Card();
	}

	public function update(int $id, string $title, int $stackId, string $type, string $owner, string $description = '', int $order = 0, ?string $duedate = null, ?int $deletedAt = null, ?bool $archived = null, ?OptionalNullableValue $done = null, ?string $startdate = null, ?string $color = null): Card {
		return new Card();
	}

	public function done(int $id): Card {
		return new Card();
	}

	/**
	 * @return list<Card>
	 */
	public function reorder(int $id, int $stackId, int $order): array {
		return [];
	}

	public function delete(int $id): Card {
		return new Card();
	}
}
