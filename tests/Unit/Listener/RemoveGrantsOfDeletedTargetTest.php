<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Listener;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Listener\RemoveGrantsOfDeletedTarget;
use OCP\EventDispatcher\Event;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\IGroup;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;

class RemoveGrantsOfDeletedTargetTest extends TestCase {
	public function testRemovesTheGrantsOfADeletedUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$store = $this->createMock(GrantStore::class);
		$store->expects($this->once())->method('removeTarget')->with(Grant::TARGET_USER, 'alice');

		(new RemoveGrantsOfDeletedTarget($store))->handle(new UserDeletedEvent($user));
	}

	public function testRemovesTheGrantsOfADeletedGroup(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('ops');
		$store = $this->createMock(GrantStore::class);
		$store->expects($this->once())->method('removeTarget')->with(Grant::TARGET_GROUP, 'ops');

		(new RemoveGrantsOfDeletedTarget($store))->handle(new GroupDeletedEvent($group));
	}

	public function testIgnoresOtherEvents(): void {
		$store = $this->createMock(GrantStore::class);
		$store->expects($this->never())->method('removeTarget');

		(new RemoveGrantsOfDeletedTarget($store))->handle(new Event());
	}
}
