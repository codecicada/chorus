<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Grants\UserGrantIdRepair;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * spec: grants, user grants are stored under the user's own id.
 */
class UserGrantIdRepairTest extends TestCase {
	private GrantStore&MockObject $store;
	private UserGrantIdRepair $repair;

	protected function setUp(): void {
		$this->store = $this->createMock(GrantStore::class);
		$users = $this->createMock(IUserManager::class);
		// Nextcloud finds a user whatever the letter case of the id.
		$users->method('get')->willReturnCallback(function (string $typed): ?IUser {
			$uid = ['alice' => 'alice', 'bob' => 'Bob'][strtolower($typed)] ?? null;
			if ($uid === null) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});
		$this->repair = new UserGrantIdRepair($this->store, $users);
	}

	private static function user(string $id, string $app, Level $level): Grant {
		return new Grant(Grant::TARGET_USER, $id, $app, $level);
	}

	public function testMovesAGrantTypedWithOtherLetterCase(): void {
		$typed = self::user('Alice', 'files', Level::None);
		$this->store->method('list')->willReturn([$typed, self::user('Bob', 'files', Level::Read)]);
		$this->store->expects($this->once())->method('changeTargetId')->with($typed, 'alice');
		$this->store->expects($this->never())->method('remove');

		$this->assertSame(1, $this->repair->run());
	}

	public function testKeepsTheGrantUnderTheExactIdAndRemovesTheOther(): void {
		$this->store->method('list')->willReturn([
			self::user('ALICE', 'files', Level::None),
			self::user('alice', 'files', Level::Delete),
		]);
		$this->store->expects($this->never())->method('changeTargetId');
		$this->store->expects($this->once())->method('remove')->with(Grant::TARGET_USER, 'ALICE', 'files');

		$this->assertSame(1, $this->repair->run());
	}

	public function testTwoMiscasedGrantsForOneAppLeaveOne(): void {
		$first = self::user('Alice', 'notes', Level::None);
		$this->store->method('list')->willReturn([$first, self::user('ALICE', 'notes', Level::Write)]);
		$this->store->expects($this->once())->method('changeTargetId')->with($first, 'alice');
		$this->store->expects($this->once())->method('remove')->with(Grant::TARGET_USER, 'ALICE', 'notes');

		$this->assertSame(2, $this->repair->run());
	}

	public function testLeavesGroupsDefaultsAndUnknownUsersAlone(): void {
		$this->store->method('list')->willReturn([
			new Grant(Grant::TARGET_GROUP, 'Ops', 'files', Level::Read),
			new Grant(Grant::TARGET_DEFAULT, null, 'files', Level::Read),
			self::user('Gone', 'files', Level::None),
			self::user('alice', 'files', Level::Read),
		]);
		$this->store->expects($this->never())->method('changeTargetId');
		$this->store->expects($this->never())->method('remove');

		$this->assertSame(0, $this->repair->run());
	}
}
