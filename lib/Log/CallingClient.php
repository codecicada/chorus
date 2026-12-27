<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

/**
 * The client behind a logged call, copied into the entry so that it outlives the client itself.
 */
final class CallingClient {
	public const OAUTH = 'oauth';
	public const APP_PASSWORD = 'app_password';
	public const LOGIN_PASSWORD = 'password';

	/**
	 * @param string $kind one of the constants above
	 * @param ?string $ref the OAuth grant id, or the id of the app password; names are not unique
	 * @param ?string $name as its owner or the client itself chose it, so text from outside
	 */
	public function __construct(
		public readonly string $kind,
		public readonly ?string $ref = null,
		public readonly ?string $name = null,
	) {
	}
}
