<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Listener;

use OCA\Chorus\Listener\RevokeOAuthOfChangedPassword;
use OCA\Chorus\Listener\RevokeOAuthOfDisabledUser;
use OCA\Chorus\OAuth\Code;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\UserChangedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * spec: oauth, "Token lifecycle" (password changed, user disabled, revocation fails).
 */
class RevokeOAuthListenersTest extends TestCase {
	private const NOW = 1796000000;

	private FakeOAuthStore $store;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		foreach (['alice', 'bob'] as $uid) {
			$this->store->addToken(new Token("$uid-access", Token::ACCESS, "g-$uid", 'desk', $uid, self::NOW + 3600));
			$this->store->addToken(new Token("$uid-refresh", Token::REFRESH, "g-$uid", 'desk', $uid, self::NOW + 86400));
		}
		$this->store->addCode(new Code('alice-code', 'desk', 'alice', 'https://a.example/cb', str_repeat('a', 43), self::NOW + 600));
	}

	private function tokens(): TokenService {
		return new TokenService($this->store, $this->createMock(ITimeFactory::class), $this->createMock(ISecureRandom::class), $this->createMock(IUserManager::class));
	}

	private function alice(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		return $user;
	}

	private function assertAliceRevoked(): void {
		$this->assertSame(['bob-access', 'bob-refresh'], array_keys($this->store->tokens));
		$this->assertSame([], $this->store->codes);
	}

	public function testPasswordChangeRevokesTheUsersCodesAndTokens(): void {
		(new RevokeOAuthOfChangedPassword($this->tokens(), $this->createMock(LoggerInterface::class)))
			->handle(new PasswordUpdatedEvent($this->alice(), 'new password'));
		$this->assertAliceRevoked();
	}

	/** @return iterable<string, array{mixed}> */
	public static function disabledValues(): iterable {
		yield 'bool' => [false];
		yield 'string false' => ['false'];
		yield 'string 0' => ['0'];
		yield 'int 0' => [0];
	}

	#[DataProvider('disabledValues')]
	public function testDisablingRevokesTheUsersCodesAndTokens(mixed $value): void {
		(new RevokeOAuthOfDisabledUser($this->tokens(), $this->createMock(LoggerInterface::class)))
			->handle(new UserChangedEvent($this->alice(), 'enabled', $value, true));
		$this->assertAliceRevoked();
	}

	/** @return iterable<string, array{string, mixed}> */
	public static function otherChanges(): iterable {
		yield 'enabled' => ['enabled', true];
		yield 'string true' => ['enabled', 'true'];
		yield 'display name' => ['displayName', 'Alice'];
		yield 'email' => ['eMailAddress', ''];
	}

	#[DataProvider('otherChanges')]
	public function testOtherChangesRevokeNothing(string $feature, mixed $value): void {
		(new RevokeOAuthOfDisabledUser($this->tokens(), $this->createMock(LoggerInterface::class)))
			->handle(new UserChangedEvent($this->alice(), $feature, $value));
		$this->assertCount(4, $this->store->tokens);
		$this->assertCount(1, $this->store->codes);
	}

	/** @return iterable<string, array{string}> */
	public static function failingRevocations(): iterable {
		yield 'password' => ['password'];
		yield 'disable' => ['disable'];
	}

	#[DataProvider('failingRevocations')]
	public function testAFailedRevocationIsLoggedAndDoesNotThrow(string $change): void {
		$tokens = $this->createMock(TokenService::class);
		$tokens->expects($this->once())->method('revokeUser')->with('alice')->willThrowException(new \RuntimeException('database is gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('alice'),
			$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) instanceof \RuntimeException),
		);

		if ($change === 'password') {
			(new RevokeOAuthOfChangedPassword($tokens, $logger))->handle(new PasswordUpdatedEvent($this->alice(), 'new password'));
		} else {
			(new RevokeOAuthOfDisabledUser($tokens, $logger))->handle(new UserChangedEvent($this->alice(), 'enabled', false, true));
		}
	}
}
