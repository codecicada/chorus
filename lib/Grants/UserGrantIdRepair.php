<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCP\IUserManager;

/**
 * Rewrites user grants stored under a user id typed with other letter case than the user's own
 * id. Before 0.17.4 such a grant was stored as typed and never matched, because grants are
 * looked up by the exact id. A grant already stored under the exact id is the one that applied,
 * so it is kept and the other one is removed. Grants of users that no longer exist are left as
 * they are.
 */
class UserGrantIdRepair {
	public function __construct(
		private GrantStore $store,
		private IUserManager $userManager,
	) {
	}

	/**
	 * @return int the number of grants rewritten or removed
	 */
	public function run(): int {
		$grants = array_values(array_filter(
			$this->store->list(),
			static fn (Grant $grant): bool => $grant->targetType === Grant::TARGET_USER && $grant->targetId !== null,
		));
		$exact = [];
		foreach ($grants as $grant) {
			$exact[self::key($grant->appId, (string)$grant->targetId)] = true;
		}
		$repaired = 0;
		foreach ($grants as $grant) {
			$typed = (string)$grant->targetId;
			$uid = $this->userManager->get($typed)?->getUID();
			if ($uid === null || $uid === $typed) {
				continue;
			}
			if (isset($exact[self::key($grant->appId, $uid)])) {
				$this->store->remove(Grant::TARGET_USER, $typed, $grant->appId);
			} else {
				$this->store->changeTargetId($grant, $uid);
				$exact[self::key($grant->appId, $uid)] = true;
			}
			$repaired++;
		}
		return $repaired;
	}

	private static function key(string $appId, string $uid): string {
		return $appId . "\0" . $uid;
	}
}
