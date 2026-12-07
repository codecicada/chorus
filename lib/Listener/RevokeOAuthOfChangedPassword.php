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
use OCP\User\Events\PasswordUpdatedEvent;
use Psr\Log\LoggerInterface;

/**
 * Deletes a user's OAuth codes and tokens when the password changes (spec: oauth, "Token lifecycle").
 *
 * Nextcloud fires the event for the user's own change, a reset by mail and an admin reset. A
 * failure is logged, never thrown, so it cannot stop the password change.
 *
 * @template-implements IEventListener<PasswordUpdatedEvent>
 */
class RevokeOAuthOfChangedPassword implements IEventListener {
	public function __construct(
		private TokenService $tokens,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof PasswordUpdatedEvent) {
			return;
		}
		$uid = $event->getUser()->getUID();
		try {
			$this->tokens->revokeUser($uid);
		} catch (\Throwable $e) {
			$this->logger->error('Could not revoke the Chorus OAuth tokens of ' . $uid . ' after a password change', ['exception' => $e]);
		}
	}
}
