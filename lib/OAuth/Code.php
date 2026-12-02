<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * An authorization code, stored by its hash (spec: oauth, "Consent").
 */
final class Code {
	public function __construct(
		public readonly string $hash,
		public readonly string $clientId,
		public readonly string $userId,
		public readonly string $redirectUri,
		public readonly string $codeChallenge,
		public readonly int $expiresAt,
	) {
	}
}
