<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

use OCP\IUser;

/**
 * Who calls a tool.
 *
 * The user is also the signed-in user of the request, so the app's own services apply that user's
 * permissions as they do for a web request.
 */
final class ToolContext {
	public function __construct(
		public readonly IUser $user,
	) {
	}

	public function getUserId(): string {
		return $this->user->getUID();
	}
}
