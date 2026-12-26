<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Listener;

use OCA\Chorus\Log\ToolCallStore;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Deletes a deleted user's logged tool calls (spec: tool-call-log, "Retention").
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class RemoveToolCallsOfDeletedUser implements IEventListener {
	public function __construct(
		private ToolCallStore $store,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->store->deleteUser($event->getUser()->getUID());
		}
	}
}
