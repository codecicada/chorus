<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\BackgroundJob;

use OCA\Chorus\Log\ToolCallLog;
use OCA\Chorus\Log\ToolCallStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Daily: deletes logged tool calls that are too old (spec: tool-call-log, "Retention").
 * ToolCallLimits limits how many stay.
 */
class ToolCallCleanup extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private ToolCallStore $store,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		$this->store->deleteBefore($this->time->getTime() - ToolCallLog::KEEP_DAYS * 86400);
	}
}
