<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\AppClients;

use OCA\Chorus\AppClients\AppClient;
use OCA\Chorus\AppClients\IAppClientStore;
use OCA\Chorus\Grants\Level;

/**
 * The app-password clients in memory, with the rules of AppClientStore.
 */
class FakeAppClientStore implements IAppClientStore {
	/** @var array<int, AppClient> */
	public array $clients = [];
	/** @var (\Closure(): void)|null runs once before the next add(), as another request would */
	public ?\Closure $beforeAdd = null;
	public int $refreshes = 0;
	public ?\Throwable $failure = null;

	public function find(int $tokenId): ?AppClient {
		$this->fail();
		return $this->clients[$tokenId] ?? null;
	}

	public function add(AppClient $client): void {
		$this->fail();
		$other = $this->beforeAdd;
		$this->beforeAdd = null;
		if ($other !== null) {
			$other();
		}
		$this->clients[$client->tokenId] ??= $client;
	}

	public function refresh(int $tokenId, string $name, int $lastUsed): void {
		$this->fail();
		$this->refreshes++;
		$old = $this->clients[$tokenId] ?? null;
		if ($old !== null) {
			$this->clients[$tokenId] = new AppClient($tokenId, $old->userId, $name, $lastUsed, $old->maxLevel);
		}
	}

	public function listUser(string $userId): array {
		$own = array_values(array_filter($this->clients, static fn (AppClient $c): bool => $c->userId === $userId && $c->maxLevel !== Level::None));
		usort($own, static fn (AppClient $a, AppClient $b): int => $b->lastUsed <=> $a->lastUsed);
		return $own;
	}

	public function setLevel(string $userId, int $tokenId, Level $level): bool {
		$old = $this->clients[$tokenId] ?? null;
		if ($old === null || $old->userId !== $userId || $old->maxLevel === Level::None) {
			return false;
		}
		$this->clients[$tokenId] = new AppClient($tokenId, $userId, $old->name, $old->lastUsed, $level);
		return true;
	}

	public function retire(int $tokenId, int $now): void {
		$this->fail();
		$old = $this->clients[$tokenId] ?? null;
		if ($old !== null) {
			$this->clients[$tokenId] = new AppClient($tokenId, $old->userId, $old->name, $now, Level::None);
		}
	}

	public function deleteUser(string $userId): void {
		$this->fail();
		$this->clients = array_filter($this->clients, static fn (AppClient $c): bool => $c->userId !== $userId);
	}

	public function deleteUnused(int $usedBefore, int $retiredBefore): void {
		$this->clients = array_filter($this->clients, static fn (AppClient $c): bool => match ($c->maxLevel) {
			null => $c->lastUsed >= $usedBefore,
			Level::None => $c->lastUsed >= $retiredBefore,
			default => true,
		});
	}

	private function fail(): void {
		if ($this->failure !== null) {
			throw $this->failure;
		}
	}
}
