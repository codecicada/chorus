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
use OCP\User\Events\UserDeletedEvent;

/**
 * Deletes a deleted user's OAuth codes and tokens (spec: oauth, "Token lifecycle").
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class RemoveOAuthOfDeletedUser implements IEventListener {
	public function __construct(
		private TokenService $tokens,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->tokens->revokeUser($event->getUser()->getUID());
		}
	}
}
