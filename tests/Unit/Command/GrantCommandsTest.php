<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Command;

use OCA\Chorus\Command\GrantFallback;
use OCA\Chorus\Command\GrantList;
use OCA\Chorus\Command\GrantRemove;
use OCA\Chorus\Command\GrantSet;
use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\Level;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class GrantCommandsTest extends TestCase {
	private GrantStore&MockObject $store;
	private IUserManager&MockObject $userManager;
	private IGroupManager&MockObject $groupManager;
	/** @var array<string, string> app config */
	private array $config = [];

	protected function setUp(): void {
		$this->store = $this->createMock(GrantStore::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			// Nextcloud finds a user whatever the letter case of the id.
			if (strtolower($uid) !== 'alice') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
			return $user;
		});
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if ($gid !== 'ops') {
				return null;
			}
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn('ops');
			return $group;
		});
	}

	private function fallbackGrant(): FallbackGrant {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default): string => $this->config[$key] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		return new FallbackGrant($appConfig);
	}

	private function grantInput(): GrantInput {
		return new GrantInput($this->userManager, $this->groupManager);
	}

	private function set(): CommandTester {
		return new CommandTester(new GrantSet($this->store, $this->grantInput()));
	}

	private function remove(): CommandTester {
		return new CommandTester(new GrantRemove($this->store, $this->grantInput()));
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, ?string}>
	 */
	public static function targets(): array {
		return [
			'user' => [['--user' => 'alice'], Grant::TARGET_USER, 'alice'],
			'group' => [['--group' => 'ops'], Grant::TARGET_GROUP, 'ops'],
			'default' => [['--default' => true], Grant::TARGET_DEFAULT, null],
		];
	}

	/**
	 * @param array<string, mixed> $target
	 */
	#[DataProvider('targets')]
	public function testSetsAGrant(array $target, string $type, ?string $id): void {
		$this->store->expects($this->once())->method('set')->with($type, $id, 'files', Level::Delete);
		$tester = $this->set();

		$status = $tester->execute(['app' => 'files', 'level' => 'delete'] + $target);

		$this->assertSame(0, $status, $tester->getDisplay());
	}

	/**
	 * @param array<string, mixed> $target
	 */
	#[DataProvider('targets')]
	public function testRemovesAGrant(array $target, string $type, ?string $id): void {
		$this->store->expects($this->once())->method('remove')->with($type, $id, 'files')->willReturn(true);
		$tester = $this->remove();

		$status = $tester->execute(['app' => 'files'] + $target);

		$this->assertSame(0, $status, $tester->getDisplay());
	}

	public function testRemovingAMissingGrantSaysSo(): void {
		$this->store->method('remove')->willReturn(false);
		$tester = $this->remove();

		$status = $tester->execute(['app' => 'files', '--user' => 'alice']);

		$this->assertSame(0, $status);
		$this->assertStringContainsString('No grant to remove', $tester->getDisplay());
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function refusedSets(): array {
		return [
			'invalid level' => [['app' => 'files', 'level' => 'admin', '--user' => 'alice'], 'Unknown level: admin'],
			'unknown user' => [['app' => 'files', 'level' => 'read', '--user' => 'nobody'], 'Unknown user: nobody'],
			'unknown group' => [['app' => 'files', 'level' => 'read', '--group' => 'nobody'], 'Unknown group: nobody'],
			'invalid app id' => [['app' => 'My-App', 'level' => 'read', '--default' => true], 'Invalid app id: My-App'],
			'two targets' => [['app' => 'files', 'level' => 'read', '--user' => 'alice', '--default' => true], 'Give exactly one of --user, --group or --default'],
			'no target' => [['app' => 'files', 'level' => 'read'], 'Give exactly one of --user, --group or --default'],
		];
	}

	/**
	 * @param array<string, mixed> $input
	 */
	#[DataProvider('refusedSets')]
	public function testRefusesASetAndChangesNothing(array $input, string $message): void {
		$this->store->expects($this->never())->method('set');
		$tester = $this->set();

		$status = $tester->execute($input);

		$this->assertSame(1, $status);
		$this->assertStringContainsString($message, $tester->getDisplay());
	}

	public function testRefusesARemoveWithoutATargetAndChangesNothing(): void {
		$this->store->expects($this->never())->method('remove');
		$tester = $this->remove();

		$status = $tester->execute(['app' => 'files']);

		$this->assertSame(1, $status);
		$this->assertStringContainsString('Give exactly one of --user, --group or --default', $tester->getDisplay());
	}

	public function testListsGrantsAsJson(): void {
		$this->store->expects($this->once())->method('list')->with('files')->willReturn([
			new Grant(Grant::TARGET_DEFAULT, null, 'files', Level::Write),
			new Grant(Grant::TARGET_GROUP, 'ops', 'files', Level::Delete),
		]);
		$tester = new CommandTester(new GrantList($this->store, $this->grantInput(), $this->fallbackGrant()));

		$status = $tester->execute(['app' => 'files', '--output' => 'json']);

		$this->assertSame(0, $status);
		$this->assertSame([
			['app' => 'files', 'target' => 'default', 'id' => null, 'level' => 'write'],
			['app' => 'files', 'target' => 'group', 'id' => 'ops', 'level' => 'delete'],
		], json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR));
	}

	public function testListsEveryGrantAsATable(): void {
		$this->store->expects($this->once())->method('list')->with(null)->willReturn([
			new Grant(Grant::TARGET_USER, 'alice', 'files', Level::None),
		]);
		$tester = new CommandTester(new GrantList($this->store, $this->grantInput(), $this->fallbackGrant()));

		$status = $tester->execute([]);

		$this->assertSame(0, $status);
		$this->assertMatchesRegularExpression('/files\s+\|\s+user\s+\|\s+alice\s+\|\s+none/', $tester->getDisplay());
	}

	public function testRefusesAnInvalidAppIdInTheList(): void {
		$this->store->expects($this->never())->method('list');
		$tester = new CommandTester(new GrantList($this->store, $this->grantInput(), $this->fallbackGrant()));

		$status = $tester->execute(['app' => 'My-App']);

		$this->assertSame(1, $status);
		$this->assertStringContainsString('Invalid app id: My-App', $tester->getDisplay());
	}

	// spec: grants, "Fallback grant"

	public function testPrintsAndSetsTheFallback(): void {
		$tester = new CommandTester(new GrantFallback($this->fallbackGrant()));

		$this->assertSame(0, $tester->execute([]));
		$this->assertSame("read\n", $tester->getDisplay());
		$this->assertSame(0, $tester->execute(['level' => 'none']));
		$this->assertSame(['fallback_grant' => 'none'], $this->config);
		$this->assertSame(0, $tester->execute([]));
		$this->assertSame("none\n", $tester->getDisplay());
	}

	public function testADestructiveFallbackIsRefused(): void {
		$tester = new CommandTester(new GrantFallback($this->fallbackGrant()));

		$this->assertSame(1, $tester->execute(['level' => 'delete']));
		$this->assertStringContainsString('The fallback must be none or read', $tester->getDisplay());
		$this->assertSame([], $this->config);
	}

	public function testTheListNamesTheFallback(): void {
		$this->config['fallback_grant'] = 'none';
		$this->store->method('list')->willReturn([]);
		$tester = new CommandTester(new GrantList($this->store, $this->grantInput(), $this->fallbackGrant()));

		$tester->execute([]);
		$this->assertSame("No grants. Every user gets none on every app.\n", $tester->getDisplay());
	}
}
