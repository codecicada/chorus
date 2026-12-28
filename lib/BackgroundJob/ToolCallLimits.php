<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\BackgroundJob;

use OCA\Chorus\Log\CallKind;
use OCA\Chorus\Log\ToolCallStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Hourly: deletes logged tool calls beyond each client's limits (spec: tool-call-log, "Limits per
 * client"). One client may make 600 calls a minute, so ToolCallCleanup's age limit does not bound
 * the table. Time-sensitive, so that Nextcloud also runs it outside its maintenance window.
 */
class ToolCallLimits extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ToolCallStore $store,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
	}

	protected function run($argument): void {
		foreach (CallKind::cases() as $kind) {
			$this->store->keepNewest($kind, $kind->limit());
		}
	}
}
