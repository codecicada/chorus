<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GrantInputTest extends TestCase {
	private GrantInput $input;

	protected function setUp(): void {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			// Nextcloud finds a user whatever the letter case of the id.
			if (strtolower($uid) !== 'alice') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
			return $user;
		});
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if ($gid !== 'ops') {
				return null;
			}
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn('ops');
			return $group;
		});
		$this->input = new GrantInput($userManager, $groupManager);
	}

	public function testAcceptsAValidAppId(): void {
		$this->assertSame('files', $this->input->app('files'));
	}

	public function testRefusesAnInvalidAppId(): void {
		$this->expectException(InvalidGrantInputException::class);
		$this->expectExceptionMessage('Invalid app id: My-App');
		$this->input->app('My-App');
	}

	public function testAcceptsALevel(): void {
		$this->assertSame(Level::Delete, $this->input->level('delete'));
	}

	public function testRefusesAnUnknownLevel(): void {
		$this->expectException(InvalidGrantInputException::class);
		$this->expectExceptionMessage('Unknown level: admin');
		$this->input->level('admin');
	}

	/**
	 * @return array<string, array{?string, ?string, bool, array{string, ?string}}>
	 */
	public static function targets(): array {
		return [
			'user' => ['alice', null, false, [Grant::TARGET_USER, 'alice']],
			'user typed with other letter case' => ['Alice', null, false, [Grant::TARGET_USER, 'alice']],
			'group' => [null, 'ops', false, [Grant::TARGET_GROUP, 'ops']],
			'default' => [null, null, true, [Grant::TARGET_DEFAULT, null]],
		];
	}

	/**
	 * @param array{string, ?string} $expected
	 */
	#[DataProvider('targets')]
	public function testAcceptsExactlyOneTarget(?string $user, ?string $group, bool $default, array $expected): void {
		$this->assertSame($expected, $this->input->target($user, $group, $default));
	}

	/**
	 * @return array<string, array{?string, ?string, bool, string}>
	 */
	public static function refusedTargets(): array {
		$count = 'Give exactly one of --user, --group or --default';
		return [
			'none' => [null, null, false, $count],
			'user and default' => ['alice', null, true, $count],
			'user and group' => ['alice', 'ops', false, $count],
			'unknown user' => ['nobody', null, false, 'Unknown user: nobody'],
			'unknown group' => [null, 'nobody', false, 'Unknown group: nobody'],
			'group typed with other letter case' => [null, 'Ops', false, 'Unknown group: Ops'],
		];
	}

	#[DataProvider('refusedTargets')]
	public function testRefusesABadTarget(?string $user, ?string $group, bool $default, string $message): void {
		$this->expectException(InvalidGrantInputException::class);
		$this->expectExceptionMessage($message);
		$this->input->target($user, $group, $default);
	}
}
