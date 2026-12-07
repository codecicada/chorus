<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\BackgroundJob\OAuthCleanup;
use OCA\Chorus\Command\OAuthRevoke;
use OCA\Chorus\Listener\RemoveOAuthOfDeletedUser;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Code;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * spec: oauth, "Token lifecycle".
 */
class OAuthLifecycleTest extends TestCase {
	private const NOW = 1796000000;

	private FakeOAuthStore $store;
	private ITimeFactory $time;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturn(self::NOW);
		foreach (['desk', 'cli'] as $client) {
			$this->store->addClient(new Client($client, $client, ['https://a.example/cb'], self::NOW - 10 * 86400));
			$this->store->addToken(new Token("alice-$client", Token::ACCESS, "g-$client", $client, 'alice', self::NOW + 3600));
		}
		$this->store->addToken(new Token('bob-desk', Token::ACCESS, 'g-bob', 'desk', 'bob', self::NOW + 3600));
		$this->store->addCode(new Code('alice-code', 'desk', 'alice', 'https://a.example/cb', str_repeat('a', 43), self::NOW + 600));
	}

	private function tokens(): TokenService {
		return new TokenService($this->store, $this->time, $this->createMock(ISecureRandom::class), $this->createMock(IUserManager::class));
	}

	public function testRevokeAUsersTokens(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'alice');
		$tester = new CommandTester(new OAuthRevoke($this->tokens(), $users));

		$this->assertSame(0, $tester->execute(['user' => 'alice']));
		$this->assertStringContainsString('Revoked 3 codes and tokens of alice', $tester->getDisplay());
		$this->assertSame(['bob-desk'], array_keys($this->store->tokens));
		$this->assertSame([], $this->store->codes);

		$this->assertSame(1, $tester->execute(['user' => 'nobody']));
		$this->assertStringContainsString('Not found: user nobody', $tester->getDisplay());
	}

	public function testDeletedUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		(new RemoveOAuthOfDeletedUser($this->tokens()))->handle(new UserDeletedEvent($user));

		$this->assertSame(['bob-desk'], array_keys($this->store->tokens));
		$this->assertSame([], $this->store->codes);
	}

	public function testCleanup(): void {
		$this->store->addClient(new Client('unused', 'Unused', ['https://a.example/cb'], self::NOW - 2 * 86400));
		$this->store->addClient(new Client('fresh', 'Fresh', ['https://a.example/cb'], self::NOW - 3600));
		$this->store->addToken(new Token('old', Token::ACCESS, 'g-old', 'cli', 'carol', self::NOW - 1));

		$job = new OAuthCleanup($this->time, $this->store);
		$this->assertSame(86400, $job->getInterval());
		// TimedJob::start() needs a running Nextcloud for its logger, so run the job's work directly.
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);

		$this->assertArrayNotHasKey('old', $this->store->tokens);
		$this->assertArrayNotHasKey('unused', $this->store->clients);
		$this->assertArrayHasKey('fresh', $this->store->clients);
		$this->assertArrayHasKey('desk', $this->store->clients);
	}
}
