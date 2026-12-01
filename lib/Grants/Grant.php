<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

/**
 * One stored grant: a level on one app for a user, a group, or as the app's default.
 */
final class Grant {
	public const TARGET_USER = 'user';
	public const TARGET_GROUP = 'group';
	public const TARGET_DEFAULT = 'default';

	/**
	 * @param self::TARGET_* $targetType
	 * @param ?string $targetId the user or group id; null for the app default
	 */
	public function __construct(
		public readonly string $targetType,
		public readonly ?string $targetId,
		public readonly string $appId,
		public readonly Level $level,
	) {
	}
}
