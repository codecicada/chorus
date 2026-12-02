<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\BackgroundJob;

use OCA\Chorus\OAuth\IOAuthStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Daily: deletes expired codes and tokens, then clients older than a day that have nothing left
 * (spec: oauth, "Token lifecycle"). Registration is open, so this keeps unused clients from piling up.
 */
class OAuthCleanup extends TimedJob {
	private const CLIENT_GRACE = 86400;

	public function __construct(
		ITimeFactory $time,
		private IOAuthStore $store,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$now = $this->time->getTime();
		$this->store->deleteExpired($now, $now - self::CLIENT_GRACE);
	}
}
