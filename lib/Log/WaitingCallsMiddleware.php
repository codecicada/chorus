<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;

/**
 * Writes the log entries that had to wait for an open transaction. Nextcloud calls afterController()
 * once the controller has returned, on 35 after it rolled that transaction back.
 */
class WaitingCallsMiddleware extends Middleware {
	public function __construct(
		private ToolCallLog $log,
	) {
	}

	public function afterController(Controller $controller, string $methodName, Response $response): Response {
		$this->log->writeWaiting();
		return $response;
	}
}
