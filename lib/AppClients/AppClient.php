<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppClients;

use OCA\Chorus\Grants\Level;

/**
 * A client that signs in to Chorus with an app password (spec: app-clients).
 */
class AppClient {
	/**
	 * @param int $tokenId Nextcloud's id of the app password, which stays the same when it is rotated
	 * @param int $lastUsed unix time, up to an hour behind
	 * @param ?Level $maxLevel the most the client may do; null for no limit, None once the app
	 *                         password was revoked
	 */
	public function __construct(
		public readonly int $tokenId,
		public readonly string $userId,
		public readonly string $name,
		public readonly int $lastUsed,
		public readonly ?Level $maxLevel,
	) {
	}
}
