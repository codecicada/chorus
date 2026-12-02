<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * An OAuth error with its RFC 6749 or RFC 7591 code, for example invalid_grant.
 */
class OAuthError extends \RuntimeException {
	public function __construct(
		public readonly string $error,
		string $description,
	) {
		parent::__construct($description);
	}

	/**
	 * @return array{error: string, error_description: string}
	 */
	public function toArray(): array {
		return ['error' => $this->error, 'error_description' => $this->getMessage()];
	}
}
