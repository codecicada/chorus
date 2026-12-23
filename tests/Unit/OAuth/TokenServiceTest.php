<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\OAuthError;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "Consent" (codes), "Token request", "Refresh", "Bearer token at the endpoint" (expiry),
 * "Tokens only for enabled users", "Cap on a client".
 */
class TokenServiceTest extends TestCase {
	private const CALLBACK = 'http://127.0.0.1:33418/callback';
	// The challenge computed outside PHP: printf %s VERIFIER | openssl dgst -sha256 -binary | base64url.
	private const VERIFIER = 'dBjftJeZ4CVP-mJ92K1lA9ZJp3IhsNqbt0gbx2xWUxH';
	private const CHALLENGE = 'jLmo2wKx-TgARuHK3gd7FwxcTwkQs-T0fG_8JMi6IaQ';

	private FakeOAuthStore $store;
	private int $now = 1796000000;
	private int $counter = 0;
	private TokenService $service;
	/** @var array<string, bool> user id => enabled; a missing id is a user that does not exist */
	private array $users = ['alice' => true];

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(fn (int $length): string => 'r' . (++$this->counter) . str_repeat('x', $length - 1 - strlen((string)$this->counter)));
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if (!array_key_exists($uid, $this->users)) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('isEnabled')->willReturn($this->users[$uid]);
			return $user;
		});
		$this->service = new TokenService($this->store, $time, $random, $userManager);
	}

	private function code(?Level $maxLevel = null): string {
		return $this->service->issueCode('desk', 'alice', self::CALLBACK, self::CHALLENGE, $maxLevel);
	}

	/** @return array<string, mixed> */
	private function exchange(string $code, string $verifier = self::VERIFIER, string $clientId = 'desk', string $redirectUri = self::CALLBACK): array {
		return $this->service->exchangeCode($code, $clientId, $redirectUri, $verifier)->toArray();
	}

	public function testCodesAreStoredOnlyAsHashes(): void {
		$code = $this->code();
		$this->assertArrayNotHasKey($code, $this->store->codes);
		$this->assertArrayHasKey(hash('sha256', $code), $this->store->codes);
		$this->assertSame($this->now + 600, $this->store->codes[hash('sha256', $code)]->expiresAt);
	}

	public function testExchangeACode(): void {
		$tokens = $this->exchange($this->code());

		$this->assertSame(['access_token', 'token_type', 'expires_in', 'refresh_token', 'scope'], array_keys($tokens));
		$this->assertSame(['Bearer', 3600, 'mcp'], [$tokens['token_type'], $tokens['expires_in'], $tokens['scope']]);
		$this->assertSame('alice', $this->service->accessToken($tokens['access_token'])?->userId);
		$refresh = $this->store->findToken(hash('sha256', $tokens['refresh_token']));
		$this->assertSame([Token::REFRESH, $this->now + 30 * 86400], [$refresh->kind, $refresh->expiresAt]);
		$this->assertNull($this->service->accessToken($tokens['refresh_token'])?->userId);
	}

	public function testRecognisesTheFormOfItsTokens(): void {
		$this->assertTrue(TokenService::looksIssued($this->exchange($this->code())['access_token']));
		foreach (['', 'nope', 'aB3dE-fG4hJ-kL5mN-pQ6rS-tU7vW', str_repeat('a', 72), str_repeat('a', 47) . '.', str_repeat('a', 48) . "\n"] as $other) {
			$this->assertFalse(TokenService::looksIssued($other), $other);
		}
	}

	public function testWrongVerifier(): void {
		$this->assertInvalidGrant(fn () => $this->exchange($this->code(), str_repeat('v', 43)));
	}

	public function testCodeUsedTwice(): void {
		$code = $this->code();
		$this->exchange($code);
		$this->assertInvalidGrant(fn () => $this->exchange($code));
	}

	public function testCodeBoundToClientAndRedirectUri(): void {
		$this->assertInvalidGrant(fn () => $this->exchange($this->code(), clientId: 'other'));
		$this->assertInvalidGrant(fn () => $this->exchange($this->code(), redirectUri: 'http://127.0.0.1:1/cb'));
	}

	public function testExpiredCode(): void {
		$code = $this->code();
		$this->now += 601;
		$this->assertInvalidGrant(fn () => $this->exchange($code));
	}

	public function testRefreshRotates(): void {
		$first = $this->exchange($this->code());
		$second = $this->service->refresh($first['refresh_token'], 'desk')->toArray();

		$this->assertNotSame($first['access_token'], $second['access_token']);
		$this->assertSame('alice', $this->service->accessToken($second['access_token'])?->userId);
		$this->assertInvalidGrant(fn () => $this->service->refresh($second['refresh_token'], 'other'));
	}

	public function testRefreshTokenReuseRevokesTheGrant(): void {
		$first = $this->exchange($this->code());
		$second = $this->service->refresh($first['refresh_token'], 'desk')->toArray();

		$this->assertInvalidGrant(fn () => $this->service->refresh($first['refresh_token'], 'desk'));
		$this->assertNull($this->service->accessToken($second['access_token'])?->userId);
		$this->assertInvalidGrant(fn () => $this->service->refresh($second['refresh_token'], 'desk'));
	}

	public function testExpiredTokens(): void {
		$tokens = $this->exchange($this->code());
		$this->now += 3601;
		$this->assertNull($this->service->accessToken($tokens['access_token'])?->userId);
		$this->now += 30 * 86400;
		$this->assertInvalidGrant(fn () => $this->service->refresh($tokens['refresh_token'], 'desk'));
	}

	public function testUnknownTokens(): void {
		$this->assertNull($this->service->accessToken('nope')?->userId);
		$this->assertNull($this->service->accessToken('')?->userId);
		$this->assertInvalidGrant(fn () => $this->service->refresh('nope', 'desk'));
	}

	public function testNoCodeExchangeForADisabledOrDeletedUser(): void {
		$code = $this->code();
		$this->users['alice'] = false;
		$this->assertInvalidGrant(fn () => $this->exchange($code));
		$this->assertSame([], $this->store->tokens);

		$this->users = [];
		$this->assertInvalidGrant(fn () => $this->exchange($this->code()));
		$this->assertSame([], $this->store->tokens);
	}

	public function testNoRefreshForADisabledUserAndTheGrantEnds(): void {
		$tokens = $this->exchange($this->code());
		$this->users['alice'] = false;

		$this->assertInvalidGrant(fn () => $this->service->refresh($tokens['refresh_token'], 'desk'));
		$this->assertSame([], $this->store->tokens);

		$this->users['alice'] = true;
		$this->assertInvalidGrant(fn () => $this->service->refresh($tokens['refresh_token'], 'desk'));
	}

	public function testNoRefreshForAMissingUserAndTheGrantStays(): void {
		$tokens = $this->exchange($this->code());
		$this->users = [];

		$this->assertInvalidGrant(fn () => $this->service->refresh($tokens['refresh_token'], 'desk'));
		// A user backend that is briefly unreachable also returns no user: deleting the user ends the grant.
		$this->assertCount(2, $this->store->tokens);
		$this->users = ['alice' => true];
		$this->service->refresh($tokens['refresh_token'], 'desk');
	}

	public function testRevokeAUser(): void {
		$tokens = $this->exchange($this->code());
		$this->code();
		$this->assertSame(3, $this->service->revokeUser('alice'));
		$this->assertNull($this->service->accessToken($tokens['access_token'])?->userId);
	}

	/**
	 * spec: oauth, "Revoke a client": a revoke that lands while a refresh is running stays revoked.
	 */
	public function testARevokeDuringARefreshIsNotUndone(): void {
		$first = $this->exchange($this->code());
		$grantId = $this->store->findToken(hash('sha256', $first['refresh_token']))->grantId;
		// The user revokes the grant right after the refresh marked its token used.
		$racing = new class extends FakeOAuthStore {
			public ?string $revokeOnMarkUsed = null;

			public function markUsed(string $hash): bool {
				$marked = parent::markUsed($hash);
				if ($this->revokeOnMarkUsed !== null) {
					$this->deleteUserGrant('alice', $this->revokeOnMarkUsed);
				}
				return $marked;
			}
		};
		$racing->tokens = $this->store->tokens;
		$racing->revokeOnMarkUsed = $grantId;
		$service = $this->serviceOn($racing);

		$this->assertInvalidGrant(fn () => $service->refresh($first['refresh_token'], 'desk'));
		$this->assertSame([], $racing->tokens);
		$this->assertSame([], $racing->listUserGrants('alice', $this->now));
	}

	public function testTheCapPassesFromTheCodeToTheTokensAndSurvivesEveryRefresh(): void {
		$tokens = $this->exchange($this->code(Level::Read));
		$this->assertSame(Level::Read, $this->service->accessToken($tokens['access_token'])->maxLevel);
		for ($i = 0; $i < 3; $i++) {
			$tokens = $this->service->refresh($tokens['refresh_token'], 'desk')->toArray();
			$this->assertSame(Level::Read, $this->service->accessToken($tokens['access_token'])->maxLevel);
		}
		foreach ($this->store->tokens as $token) {
			$this->assertSame(Level::Read, $token->maxLevel);
		}
	}

	public function testAClientWithoutACapStaysWithoutOne(): void {
		$tokens = $this->exchange($this->code());
		$tokens = $this->service->refresh($tokens['refresh_token'], 'desk')->toArray();
		$token = $this->service->accessToken($tokens['access_token']);
		$this->assertNotNull($token);
		$this->assertNull($token->maxLevel);
	}

	/** @return iterable<string, array{?Level, list<array{string, Level}>}> the level before, and each change with the store call it follows */
	public static function levelChangesDuringARefresh(): iterable {
		yield 'before the new tokens are stored' => [Level::Delete, [['markUsed', Level::Read]]];
		yield 'between the two new tokens' => [Level::Delete, [['addToken', Level::Read]]];
		yield 'after the new tokens are stored' => [Level::Delete, [['findToken', Level::Read]]];
		yield 'again while the refresh corrects its tokens' => [Level::Delete, [['markUsed', Level::Write], ['findToken', Level::Read]]];
		yield 'raised' => [Level::Read, [['markUsed', Level::Delete]]];
		yield 'on a client without a cap' => [null, [['markUsed', Level::Read]]];
	}

	/**
	 * spec: oauth, "Level changed during a refresh": the new tokens carry the new level.
	 *
	 * @param list<array{string, Level}> $changes
	 */
	#[DataProvider('levelChangesDuringARefresh')]
	public function testALevelChangeDuringARefreshIsNotUndone(?Level $before, array $changes): void {
		$first = $this->exchange($this->code($before));
		// The user picks another level right after the named store call of the refresh.
		$racing = new class extends FakeOAuthStore {
			public string $grantId = '';
			/** @var list<array{string, Level}> */
			public array $changes = [];

			private function after(string $call): void {
				if (($this->changes[0][0] ?? null) === $call) {
					$this->setGrantLevel('alice', $this->grantId, array_shift($this->changes)[1]);
				}
			}

			public function markUsed(string $hash): bool {
				$marked = parent::markUsed($hash);
				$this->after('markUsed');
				return $marked;
			}

			public function addToken(Token $token): void {
				parent::addToken($token);
				$this->after('addToken');
			}

			public function findToken(string $hash): ?Token {
				$token = parent::findToken($hash);
				// Only the read of the used token, after the new ones are stored.
				if ($token !== null && $token->used) {
					$this->after('findToken');
				}
				return $token;
			}
		};
		$racing->tokens = $this->store->tokens;
		$racing->grantId = $this->store->findToken(hash('sha256', $first['refresh_token']))->grantId;
		$racing->changes = $changes;

		$this->serviceOn($racing)->refresh($first['refresh_token'], 'desk');

		$this->assertSame([], $racing->changes, 'every change ran');
		$this->assertCount(4, $racing->tokens);
		foreach ($racing->tokens as $token) {
			$this->assertSame(end($changes)[1], $token->maxLevel, $token->kind);
		}
	}

	/** A service like setUp()'s, for alice only, on another store. */
	private function serviceOn(FakeOAuthStore $store): TokenService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($this->now);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(fn (int $length): string => 'q' . (++$this->counter) . str_repeat('x', $length - 1 - strlen((string)$this->counter)));
		$alice = $this->createMock(IUser::class);
		$alice->method('isEnabled')->willReturn(true);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($alice);
		return new TokenService($store, $time, $random, $userManager);
	}

	private function assertInvalidGrant(callable $call): void {
		try {
			$call();
			$this->fail('expected invalid_grant');
		} catch (OAuthError $e) {
			$this->assertSame('invalid_grant', $e->error);
		}
	}
}
