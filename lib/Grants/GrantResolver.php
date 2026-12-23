<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCA\Chorus\Mcp\Caller;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * Works out a user's effective grant on an app: the user's own grant, else the highest grant of
 * the user's groups, else the app default, else the fallback grant (read unless an admin chose none).
 * The cap of the client that signed in then narrows it.
 */
class GrantResolver {
	/** @var array<string, array<string, Level>> user id => app id => effective grant, before the client's cap */
	private array $cache = [];

	public function __construct(
		private GrantStore $store,
		private IGroupManager $groupManager,
		private FallbackGrant $fallback,
		private Caller $caller,
	) {
	}

	public function effective(IUser $user, string $appId): Level {
		$uid = $user->getUID();
		$this->cache[$uid] ??= $this->load($user);
		// The cap comes after the cache: it belongs to the client of this request, not to the user.
		return $this->caller->narrow($this->cache[$uid][$appId] ?? $this->fallback->level());
	}

	/**
	 * @return array<string, Level> app id => effective grant, for apps that have any grant
	 */
	private function load(IUser $user): array {
		$groupIds = array_values(array_map('strval', $this->groupManager->getUserGroupIds($user)));
		$own = [];
		$groups = [];
		$defaults = [];
		foreach ($this->store->forUser($user->getUID(), $groupIds) as $grant) {
			switch ($grant->targetType) {
				case Grant::TARGET_USER:
					$own[$grant->appId] = $grant->level;
					break;
				case Grant::TARGET_GROUP:
					$current = $groups[$grant->appId] ?? null;
					if ($current === null || $grant->level->rank() > $current->rank()) {
						$groups[$grant->appId] = $grant->level;
					}
					break;
				case Grant::TARGET_DEFAULT:
					$defaults[$grant->appId] = $grant->level;
					break;
			}
		}
		// The left operand wins for keys present in both.
		return $own + $groups + $defaults;
	}
}
