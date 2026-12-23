<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCA\Chorus\Grants\Level;

/**
 * An access or refresh token, stored by its hash. The tokens one consent produced share a grant id.
 */
final class Token {
	public const ACCESS = 'access';
	public const REFRESH = 'refresh';

	public function __construct(
		public readonly string $hash,
		public readonly string $kind,
		public readonly string $grantId,
		public readonly string $clientId,
		public readonly string $userId,
		public readonly int $expiresAt,
		public readonly bool $used = false,
		/** The most the client may do; null is no cap. */
		public readonly ?Level $maxLevel = null,
	) {
	}
}
