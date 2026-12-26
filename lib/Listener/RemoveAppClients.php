<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Listener;

use OCA\Chorus\AppClients\IAppClientStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Authentication\Token\IToken;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * Removes the client of a revoked app password, and every client of a deleted user (spec:
 * app-clients, "Lifetime of an app-password client").
 *
 * Nextcloud caches app passwords for some seconds on each web server, and a request may already be
 * running. So the row of a revoked one stays for a day, allowing nothing: without it, such a
 * request would add the client again, without its limit.
 *
 * A failure is logged, never thrown, so it cannot stop the revocation or the deletion.
 *
 * @template-implements IEventListener<Event>
 */
class RemoveAppClients implements IEventListener {
	public function __construct(
		private IAppClientStore $store,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		try {
			if ($event instanceof UserDeletedEvent) {
				$this->store->deleteUser($event->getUser()->getUID());
			} elseif ($event instanceof TokenInvalidatedEvent && $event->getToken()->getType() !== IToken::TEMPORARY_TOKEN) {
				// Temporary tokens are browser sessions: every sign-in and sign-out ends one.
				$this->store->retire($event->getToken()->getId(), $this->time->getTime());
			}
		} catch (\Throwable $e) {
			$this->logger->error('Could not remove a Chorus app-password client', ['exception' => $e]);
		}
	}
}
