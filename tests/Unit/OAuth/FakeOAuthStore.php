<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\Grants\Level;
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

	public function saveClient(Client $client): void {
		$this->clients[$client->clientId] = $client;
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
		$this->tokens[$hash] = new Token($token->hash, $token->kind, $token->grantId, $token->clientId, $token->userId, $token->expiresAt, true, $token->maxLevel);
		return true;
	}

	public function deleteGrant(string $grantId): void {
		$this->tokens = array_filter($this->tokens, static fn (Token $t): bool => $t->grantId !== $grantId);
	}

	public function listUserGrants(string $userId, int $now): array {
		$grants = [];
		foreach ($this->tokens as $token) {
			if ($token->userId !== $userId || $token->kind !== Token::REFRESH || $token->expiresAt < $now) {
				continue;
			}
			$known = $grants[$token->grantId]['expires'] ?? null;
			if ($known === null || $token->expiresAt > $known) {
				$grants[$token->grantId] = ['grantId' => $token->grantId, 'clientId' => $token->clientId, 'expires' => $token->expiresAt, 'maxLevel' => $token->maxLevel];
			}
		}
		$grants = array_values($grants);
		usort($grants, static fn (array $a, array $b): int => $b['expires'] <=> $a['expires'] ?: strcmp($a['grantId'], $b['grantId']));
		return $grants;
	}

	public function setGrantLevel(string $userId, string $grantId, Level $level): bool {
		$found = false;
		foreach ($this->tokens as $hash => $token) {
			if ($token->grantId === $grantId && $token->userId === $userId) {
				$this->setTokenLevel((string)$hash, $level);
				$found = true;
			}
		}
		return $found;
	}

	public function setTokenLevel(string $hash, ?Level $level): void {
		$token = $this->tokens[$hash] ?? null;
		if ($token !== null) {
			$this->tokens[$hash] = new Token($token->hash, $token->kind, $token->grantId, $token->clientId, $token->userId, $token->expiresAt, $token->used, $level);
		}
	}

	public function deleteUserGrant(string $userId, string $grantId): int {
		$before = count($this->tokens);
		$this->tokens = array_filter($this->tokens, static fn (Token $t): bool => $t->grantId !== $grantId || $t->userId !== $userId);
		return $before - count($this->tokens);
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
