<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * A public client: registered (spec: oauth, "Client registration"), or known by its metadata
 * document (spec: oauth, "Document URL").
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
		public readonly ?string $documentUrl = null,
	) {
	}

	/**
	 * The host of the metadata document URL, for a client known by its document.
	 */
	public function documentHost(): ?string {
		return $this->documentUrl === null ? null : (string)parse_url($this->documentUrl, PHP_URL_HOST);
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
