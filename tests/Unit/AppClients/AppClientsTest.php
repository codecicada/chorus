<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\AppClients;

use OCA\Chorus\AppClients\AppClient;
use OCA\Chorus\AppClients\AppClients;
use OCA\Chorus\BackgroundJob\AppClientCleanup;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Listener\RemoveAppClients;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Authentication\Exceptions\ExpiredTokenException;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Exceptions\WipeTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * spec: app-clients.
 */
class AppClientsTest extends TestCase {
	private const NOW = 1_800_000_000;
	private const DAY = 86400;

	private FakeAppClientStore $store;
	/** @var array<string, IToken|\Throwable> by secret */
	private array $tokens = [];
	private int $now = self::NOW;

	protected function setUp(): void {
		$this->store = new FakeAppClientStore();
	}

	private function token(int $id, string $uid = 'alice', string $name = 'Desk', int $type = IToken::PERMANENT_TOKEN): IToken {
		$token = $this->createMock(IToken::class);
		$token->method('getId')->willReturn($id);
		$token->method('getUID')->willReturn($uid);
		$token->method('getName')->willReturn($name);
		$token->method('getType')->willReturn($type);
		return $token;
	}

	private function time(): ITimeFactory {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		return $time;
	}

	private function clients(): AppClients {
		$provider = $this->createMock(IProvider::class);
		$provider->method('getToken')->willReturnCallback(function (string $secret): IToken {
			$token = $this->tokens[$secret] ?? new InvalidTokenException();
			return $token instanceof \Throwable ? throw $token : $token;
		});
		return new AppClients($provider, $this->store, $this->time());
	}

	public function testFindsTheAppPasswordsOfTheSessionAndTheHeaderOnce(): void {
		$this->tokens = ['one' => $this->token(1), 'two' => $this->token(2), 'browser' => $this->token(3, type: IToken::TEMPORARY_TOKEN)];
		$ids = static fn (array $tokens): array => array_map(static fn (IToken $t): int => $t->getId(), array_values($tokens));
		$this->assertSame([1, 2], $ids($this->clients()->tokens('one', ['two'])));
		$this->assertSame([1], $ids($this->clients()->tokens('one', ['one'])));
		$this->assertSame([2], $ids($this->clients()->tokens(null, ['login password', 'browser', '', 'two'])));
		$this->assertSame([], $this->clients()->tokens(null, []));
	}

	/**
	 * Nextcloud signed the request in with it a moment ago, so it was changed or revoked since.
	 */
	public function testAnAppPasswordOfTheSessionThatHasEndedThrows(): void {
		$this->expectException(InvalidTokenException::class);
		$this->clients()->tokens('rotated away', []);
	}

	/** @return iterable<string, array{class-string<\Throwable>}> */
	public static function endedTokens(): iterable {
		yield 'expired' => [ExpiredTokenException::class];
		yield 'marked for wipe' => [WipeTokenException::class];
	}

	#[DataProvider('endedTokens')]
	public function testAnEndedAppPasswordInTheHeaderThrows(string $ended): void {
		$this->tokens = ['old' => new $ended($this->token(1))];
		$this->expectException($ended);
		$this->clients()->tokens(null, ['old']);
	}

	public function testAClientGetsItsRowWithoutALimitTheFirstTime(): void {
		$this->assertNull($this->clients()->limit($this->token(7)));
		$this->assertEquals([7 => new AppClient(7, 'alice', 'Desk', self::NOW, null)], $this->store->clients);
	}

	public function testTheLimitHoldsWheneverTheClientWasLastSeen(): void {
		$this->store->clients = [7 => new AppClient(7, 'alice', 'Desk', self::NOW - 400 * self::DAY, Level::Read)];
		$this->assertSame(Level::Read, $this->clients()->limit($this->token(7)));
		$this->assertSame(Level::Read, $this->clients()->limit($this->token(7)));
	}

	public function testTwoFirstRequestsAtOnceKeepOneRowAndItsLimit(): void {
		$this->store->beforeAdd = function (): void {
			$this->store->clients[7] = new AppClient(7, 'alice', 'Desk', self::NOW, Level::Read);
		};
		$this->assertSame(Level::Read, $this->clients()->limit($this->token(7)));
		$this->assertCount(1, $this->store->clients);
	}

	public function testRefreshesNameAndLastUseAtMostHourly(): void {
		$this->store->clients = [7 => new AppClient(7, 'alice', 'Desk', self::NOW, Level::Write)];
		$this->now = self::NOW + 3599;
		$this->clients()->limit($this->token(7, name: 'Laptop'));
		$this->assertSame(0, $this->store->refreshes);

		$this->now = self::NOW + 3600;
		$this->assertSame(Level::Write, $this->clients()->limit($this->token(7, name: 'Laptop')));
		$this->assertEquals(new AppClient(7, 'alice', 'Laptop', self::NOW + 3600, Level::Write), $this->store->clients[7]);
	}

	public function testALongNameIsCutByCharacter(): void {
		$this->clients()->limit($this->token(7, name: str_repeat('é', 300)));
		$this->assertSame(str_repeat('é', 200), $this->store->clients[7]->name);
	}

	public function testADatabaseErrorFailsTheRequest(): void {
		$this->store->failure = new \RuntimeException('database is gone');
		$this->expectExceptionObject($this->store->failure);
		$this->clients()->limit($this->token(7));
	}

	private function listener(?LoggerInterface $logger = null): RemoveAppClients {
		return new RemoveAppClients($this->store, $this->time(), $logger ?? $this->createMock(LoggerInterface::class));
	}

	/**
	 * Another web server, or a request already running, may still accept the app password for a few
	 * seconds. If the row were gone, such a request would add it again, without the limit.
	 */
	public function testARevokedAppPasswordLeavesTheListAndMayDoNothing(): void {
		$this->store->clients = [
			7 => new AppClient(7, 'alice', 'Desk', self::NOW - self::DAY, Level::Read),
			8 => new AppClient(8, 'alice', 'Laptop', self::NOW, Level::Read),
		];
		$this->listener()->handle(new TokenInvalidatedEvent($this->token(7)));
		$this->assertSame([8], array_map(static fn (AppClient $c): int => $c->tokenId, $this->store->listUser('alice')));
		$this->assertSame(Level::None, $this->clients()->limit($this->token(7)));
		$this->assertFalse($this->store->setLevel('alice', 7, Level::Delete));

		$this->now = self::NOW + self::DAY + 1;
		$this->cleanup();
		$this->assertSame([8], array_keys($this->store->clients));
	}

	/**
	 * Every browser sign-in and sign-out ends a session token.
	 */
	public function testAnEndedBrowserSessionTouchesNothing(): void {
		$this->store->failure = new \RuntimeException('must not be called');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$this->listener($logger)->handle(new TokenInvalidatedEvent($this->token(7, type: IToken::TEMPORARY_TOKEN)));
	}

	public function testDeletingAUserRemovesTheirClients(): void {
		$this->store->clients = [7 => new AppClient(7, 'alice', 'Desk', self::NOW, Level::Read), 8 => new AppClient(8, 'bob', 'Desk', self::NOW, null)];
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->listener()->handle(new UserDeletedEvent($user));
		$this->assertSame([8], array_keys($this->store->clients));
	}

	public function testAFailureIsLoggedAndDoesNotStopTheRevocation(): void {
		$this->store->failure = new \RuntimeException('database is gone');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error')->with($this->anything(), ['exception' => $this->store->failure]);
		$this->listener($logger)->handle(new TokenInvalidatedEvent($this->token(7)));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->listener($logger)->handle(new UserDeletedEvent($user));
	}

	private function cleanup(): void {
		(new \ReflectionMethod(AppClientCleanup::class, 'run'))->invoke(new AppClientCleanup($this->time(), $this->store), null);
	}

	public function testTheDailyJobRemovesOnlyUnusedClientsWithoutALimit(): void {
		$old = self::NOW - 30 * self::DAY - 1;
		$this->store->clients = [
			1 => new AppClient(1, 'alice', 'Unused', $old, null),
			2 => new AppClient(2, 'alice', 'Used', self::NOW - 30 * self::DAY, null),
			3 => new AppClient(3, 'alice', 'Limited', self::NOW - 4000 * self::DAY, Level::Read),
			4 => new AppClient(4, 'alice', 'Limited at delete', $old, Level::Delete),
		];
		$this->cleanup();
		$this->assertSame([2, 3, 4], array_keys($this->store->clients));
	}
}
