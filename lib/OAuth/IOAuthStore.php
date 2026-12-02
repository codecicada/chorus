<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * Where OAuth clients, codes and tokens live. Codes and tokens are stored only by their SHA-256 hash.
 */
interface IOAuthStore {
	public function addClient(Client $client): void;

	public function findClient(string $clientId): ?Client;

	public function addCode(Code $code): void;

	/**
	 * Removes the code and returns it, or null if it is unknown or another request took it first.
	 */
	public function takeCode(string $hash): ?Code;

	public function addToken(Token $token): void;

	public function findToken(string $hash): ?Token;

	/**
	 * Marks an unused refresh token as used.
	 *
	 * @return bool false if it was already used or is gone
	 */
	public function markUsed(string $hash): bool;

	public function deleteGrant(string $grantId): void;

	/**
	 * @return int the number of codes and tokens deleted
	 */
	public function deleteUser(string $userId): int;

	/**
	 * Deletes expired codes and tokens, then clients created before $createdBefore that have no code or token left.
	 *
	 * @return int the number of rows deleted
	 */
	public function deleteExpired(int $now, int $createdBefore): int;
}
