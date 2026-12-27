<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\BackgroundJob;

use OCA\Chorus\AppClients\IAppClientStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Daily: deletes app-password clients without a limit that were unused for 30 days, and those whose
 * app password was revoked more than a day ago (spec: app-clients, "Lifetime of an app-password
 * client"). A client with a limit stays, or it would come back without one.
 */
class AppClientCleanup extends TimedJob {
	private const DAY = 86400;

	public function __construct(
		ITimeFactory $time,
		private IAppClientStore $store,
	) {
		parent::__construct($time);
		$this->setInterval(self::DAY);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$now = $this->time->getTime();
		$this->store->deleteUnused($now - 30 * self::DAY, $now - self::DAY);
	}
}
