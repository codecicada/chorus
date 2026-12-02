<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * An authorization error that goes back to the client's verified redirect URI (RFC 6749 4.1.2.1).
 */
class AuthorizationRedirectError extends OAuthError {
	public function __construct(
		string $error,
		string $description,
		public readonly string $redirectUri,
		public readonly ?string $state,
	) {
		parent::__construct($error, $description);
	}

	public function location(string $issuer): string {
		return AuthorizationRequest::withQuery($this->redirectUri, [
			'error' => $this->error,
			'error_description' => $this->getMessage(),
			'state' => $this->state,
			'iss' => $issuer,
		]);
	}
}
