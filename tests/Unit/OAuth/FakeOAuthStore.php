<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Code;
use OCA\Chorus\OAuth\IOAuthStore;
use OCA\Chorus\OAuth\Token;

/**
 * IOAuthStore in memory, with the same rules as OAuthStore.
 */
class FakeOAuthStore implements IOAuthStore {
	/** @var array<string, Client> */
	public array $clients = [];
	/** @var array<string, Code> */
	public array $codes = [];
	/** @var array<string, Token> */
	public array $tokens = [];

	public function addClient(Client $client): void {
		$this->clients[$client->clientId] = $client;
	}

	public function findClient(string $clientId): ?Client {
		return $this->clients[$clientId] ?? null;
	}

	public function addCode(Code $code): void {
		$this->codes[$code->hash] = $code;
	}

	public function takeCode(string $hash): ?Code {
		$code = $this->codes[$hash] ?? null;
		unset($this->codes[$hash]);
		return $code;
	}

	public function addToken(Token $token): void {
		$this->tokens[$token->hash] = $token;
	}

	public function findToken(string $hash): ?Token {
		return $this->tokens[$hash] ?? null;
	}

	public function markUsed(string $hash): bool {
		$token = $this->tokens[$hash] ?? null;
		if ($token === null || $token->used) {
			return false;
		}
		$this->tokens[$hash] = new Token($token->hash, $token->kind, $token->grantId, $token->clientId, $token->userId, $token->expiresAt, true);
		return true;
	}

	public function deleteGrant(string $grantId): void {
		$this->tokens = array_filter($this->tokens, static fn (Token $t): bool => $t->grantId !== $grantId);
	}

	public function deleteUser(string $userId): int {
		$before = count($this->codes) + count($this->tokens);
		$this->codes = array_filter($this->codes, static fn (Code $c): bool => $c->userId !== $userId);
		$this->tokens = array_filter($this->tokens, static fn (Token $t): bool => $t->userId !== $userId);
		return $before - count($this->codes) - count($this->tokens);
	}

	public function deleteExpired(int $now, int $createdBefore): int {
		$before = count($this->codes) + count($this->tokens) + count($this->clients);
		$this->codes = array_filter($this->codes, static fn (Code $c): bool => $c->expiresAt >= $now);
		$this->tokens = array_filter($this->tokens, static fn (Token $t): bool => $t->expiresAt >= $now);
		$this->clients = array_filter($this->clients, function (Client $client) use ($createdBefore): bool {
			if ($client->createdAt >= $createdBefore) {
				return true;
			}
			foreach ([...$this->codes, ...$this->tokens] as $row) {
				if ($row->clientId === $client->clientId) {
					return true;
				}
			}
			return false;
		});
		return $before - count($this->codes) - count($this->tokens) - count($this->clients);
	}
}
