<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * The token response (spec: oauth, "Token request").
 */
final class TokenPair {
	public function __construct(
		public readonly string $accessToken,
		public readonly string $refreshToken,
		public readonly int $expiresIn,
	) {
	}

	/**
	 * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, scope: string}
	 */
	public function toArray(): array {
		return [
			'access_token' => $this->accessToken,
			'token_type' => 'Bearer',
			'expires_in' => $this->expiresIn,
			'refresh_token' => $this->refreshToken,
			'scope' => TokenService::SCOPE,
		];
	}
}
