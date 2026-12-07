<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Listener;

use OCA\Chorus\OAuth\TokenService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserChangedEvent;
use Psr\Log\LoggerInterface;

/**
 * Deletes a user's OAuth codes and tokens when the user is disabled (spec: oauth, "Token lifecycle"),
 * so enabling the user again does not bring them back.
 *
 * Nextcloud passes the new state as a bool; the stored forms are accepted too, in case a backend
 * passes those. A failure is logged, never thrown, so it cannot stop the disable.
 *
 * @template-implements IEventListener<UserChangedEvent>
 */
class RevokeOAuthOfDisabledUser implements IEventListener {
	public function __construct(
		private TokenService $tokens,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof UserChangedEvent || $event->getFeature() !== 'enabled'
			|| !in_array($event->getValue(), [false, 0, '0', 'false'], true)) {
			return;
		}
		$uid = $event->getUser()->getUID();
		try {
			$this->tokens->revokeUser($uid);
		} catch (\Throwable $e) {
			$this->logger->error('Could not revoke the Chorus OAuth tokens of ' . $uid . ' after it was disabled', ['exception' => $e]);
		}
	}
}
