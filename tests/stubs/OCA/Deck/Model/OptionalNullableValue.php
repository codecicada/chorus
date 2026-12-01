<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Model;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class OptionalNullableValue {
	public function __construct(
		private mixed $value,
	) {
	}

	public function getValue(): mixed {
		return $this->value;
	}
}
