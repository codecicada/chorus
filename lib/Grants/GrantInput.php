<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCA\Chorus\Tools\ToolRegistry;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Checks what an admin asks for before a grant changes. The occ commands and the admin API both
 * use it, so they refuse the same input with the same message.
 */
class GrantInput {
	public function __construct(
		private IUserManager $userManager,
		private IGroupManager $groupManager,
	) {
	}

	/**
	 * @throws InvalidGrantInputException
	 */
	public function app(string $appId): string {
		if (!preg_match(ToolRegistry::APP_ID_PATTERN, $appId)) {
			throw new InvalidGrantInputException('Invalid app id: ' . $appId);
		}
		return $appId;
	}

	/**
	 * @throws InvalidGrantInputException
	 */
	public function level(string $name): Level {
		return Level::tryFrom($name) ?? throw new InvalidGrantInputException('Unknown level: ' . $name);
	}

	/**
	 * Exactly one of a user, a group or the app default.
	 *
	 * @return array{Grant::TARGET_*, ?string} target type and id
	 * @throws InvalidGrantInputException
	 */
	public function target(?string $user, ?string $group, bool $default): array {
		if (count(array_filter([$user !== null, $group !== null, $default])) !== 1) {
			throw new InvalidGrantInputException('Give exactly one of --user, --group or --default');
		}
		if ($user !== null) {
			if (!$this->userManager->userExists($user)) {
				throw new InvalidGrantInputException('Unknown user: ' . $user);
			}
			return [Grant::TARGET_USER, $user];
		}
		if ($group !== null) {
			if (!$this->groupManager->groupExists($group)) {
				throw new InvalidGrantInputException('Unknown group: ' . $group);
			}
			return [Grant::TARGET_GROUP, $group];
		}
		return [Grant::TARGET_DEFAULT, null];
	}
}
