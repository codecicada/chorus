<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * A registered public client (spec: oauth, "Client registration").
 */
final class Client {
	/**
	 * @param list<string> $redirectUris
	 */
	public function __construct(
		public readonly string $clientId,
		public readonly string $name,
		public readonly array $redirectUris,
		public readonly int $createdAt,
	) {
	}

	/**
	 * @return array<string, mixed> the RFC 7591 registration response
	 */
	public function toMetadata(): array {
		return [
			'client_id' => $this->clientId,
			'client_id_issued_at' => $this->createdAt,
			'client_name' => $this->name,
			'redirect_uris' => $this->redirectUris,
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'token_endpoint_auth_method' => 'none',
		];
	}
}
