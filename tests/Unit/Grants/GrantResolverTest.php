<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantResolver;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\Level;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GrantResolverTest extends TestCase {
	private GrantStore&MockObject $store;
	private IGroupManager&MockObject $groupManager;
	private IUser&MockObject $user;
	/** @var list<Grant> */
	private array $grants = [];
	/** @var list<string> */
	private array $groups = [];
	private Level $fallback = Level::Read;

	protected function setUp(): void {
		$this->store = $this->createMock(GrantStore::class);
		$this->store->method('forUser')->willReturnCallback(function (string $uid, array $groupIds): array {
			$this->assertSame('alice', $uid);
			$this->assertSame($this->groups, $groupIds);
			return $this->grants;
		});
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->groupManager->method('getUserGroupIds')->willReturnCallback(fn (): array => $this->groups);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
	}

	private function fallbackGrant(): FallbackGrant {
		$fallback = $this->createMock(FallbackGrant::class);
		$fallback->method('level')->willReturnCallback(fn (): Level => $this->fallback);
		return $fallback;
	}

	private function effective(string $appId = 'files'): Level {
		return (new GrantResolver($this->store, $this->groupManager, $this->fallbackGrant()))->effective($this->user, $appId);
	}

	public function testNoGrantGivesRead(): void {
		$this->assertSame(Level::Read, $this->effective());
	}

	public function testFallbackNone(): void {
		$this->fallback = Level::None;
		$this->grants = [new Grant(Grant::TARGET_GROUP, 'staff', 'deck', Level::Write)];
		$this->groups = ['staff'];

		$this->assertSame(Level::None, $this->effective());
		$this->assertSame(Level::Write, $this->effective('deck'));
	}

	public function testAppDefault(): void {
		$this->grants = [new Grant(Grant::TARGET_DEFAULT, null, 'files', Level::Write)];

		$this->assertSame(Level::Write, $this->effective());
		$this->assertSame(Level::Read, $this->effective('deck'));
	}

	public function testHighestGroupGrantWins(): void {
		$this->groups = ['staff', 'ops'];
		$this->grants = [
			new Grant(Grant::TARGET_GROUP, 'ops', 'files', Level::Delete),
			new Grant(Grant::TARGET_GROUP, 'staff', 'files', Level::Write),
		];

		$this->assertSame(Level::Delete, $this->effective());
	}

	public function testGroupGrantBeatsTheDefault(): void {
		$this->groups = ['staff'];
		$this->grants = [
			new Grant(Grant::TARGET_DEFAULT, null, 'files', Level::Delete),
			new Grant(Grant::TARGET_GROUP, 'staff', 'files', Level::Read),
		];

		$this->assertSame(Level::Read, $this->effective());
	}

	public function testUserGrantOverridesGroups(): void {
		$this->groups = ['ops'];
		$this->grants = [
			new Grant(Grant::TARGET_USER, 'alice', 'files', Level::None),
			new Grant(Grant::TARGET_GROUP, 'ops', 'files', Level::Delete),
		];

		$this->assertSame(Level::None, $this->effective());
	}

	public function testLoadsTheGrantsOnceForSeveralApps(): void {
		$store = $this->createMock(GrantStore::class);
		$store->expects($this->once())->method('forUser')->willReturn([]);
		$resolver = new GrantResolver($store, $this->groupManager, $this->fallbackGrant());

		$resolver->effective($this->user, 'files');
		$resolver->effective($this->user, 'deck');
	}
}
