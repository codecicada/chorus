<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\OAuth\Token;
use PHPUnit\Framework\TestCase;

/**
 * The per-user grant queries of IOAuthStore (spec: oauth, "List own clients", "Revoke own client"),
 * on the in-memory store that follows OAuthStore's rules. Smoke runs them against the database.
 */
class UserGrantsTest extends TestCase {
	private const NOW = 1_000_000;

	private FakeOAuthStore $store;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		// alice: grant g1 with a used and a newer refresh token, grant g2 with only an expired one.
		$this->add('a1', Token::ACCESS, 'g1', 'desk', 'alice', self::NOW + 3600);
		$this->add('r1', Token::REFRESH, 'g1', 'desk', 'alice', self::NOW + 100, true);
		$this->add('r2', Token::REFRESH, 'g1', 'desk', 'alice', self::NOW + 500);
		$this->add('r3', Token::REFRESH, 'g2', 'desk', 'alice', self::NOW - 1);
		$this->add('r4', Token::REFRESH, 'g3', 'cli', 'alice', self::NOW + 900);
		// bob: grant g4.
		$this->add('a5', Token::ACCESS, 'g4', 'laptop', 'bob', self::NOW + 3600);
		$this->add('r5', Token::REFRESH, 'g4', 'laptop', 'bob', self::NOW + 700);
	}

	private function add(string $hash, string $kind, string $grantId, string $clientId, string $userId, int $expiresAt, bool $used = false): void {
		$this->store->addToken(new Token($hash, $kind, $grantId, $clientId, $userId, $expiresAt, $used));
	}

	public function testListsOnlyTheUsersLiveGrantsNewestExpiryFirst(): void {
		$this->assertSame([
			['grantId' => 'g3', 'clientId' => 'cli', 'expires' => self::NOW + 900],
			['grantId' => 'g1', 'clientId' => 'desk', 'expires' => self::NOW + 500],
		], $this->store->listUserGrants('alice', self::NOW));
		$this->assertSame([], $this->store->listUserGrants('carol', self::NOW));
	}

	public function testDeletesOnlyTheUsersOwnGrant(): void {
		$this->assertSame(0, $this->store->deleteUserGrant('bob', 'g1'));
		$this->assertNotNull($this->store->findToken('a1'));

		$this->assertSame(3, $this->store->deleteUserGrant('alice', 'g1'));
		foreach (['a1', 'r1', 'r2'] as $hash) {
			$this->assertNull($this->store->findToken($hash), $hash);
		}
		$this->assertNotNull($this->store->findToken('r4'));
		$this->assertNotNull($this->store->findToken('r5'));
		$this->assertSame(0, $this->store->deleteUserGrant('alice', 'nope'));
	}
}
