<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Listener;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantStore;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

/**
 * Removes the grants of a deleted user or group, so a new user or group with the same id starts
 * from the default.
 *
 * @template-implements IEventListener<Event>
 */
class RemoveGrantsOfDeletedTarget implements IEventListener {
	public function __construct(
		private GrantStore $store,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->store->removeTarget(Grant::TARGET_USER, $event->getUser()->getUID());
		} elseif ($event instanceof GroupDeletedEvent) {
			$this->store->removeTarget(Grant::TARGET_GROUP, $event->getGroup()->getGID());
		}
	}
}
