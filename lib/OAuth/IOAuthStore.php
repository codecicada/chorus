<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCA\Chorus\Grants\Level;

/**
 * Where OAuth clients, codes and tokens live. Codes and tokens are stored only by their SHA-256 hash.
 */
interface IOAuthStore {
	public function addClient(Client $client): void;

	public function findClient(string $clientId): ?Client;

	/**
	 * Stores the client, replacing a stored one with the same id.
	 */
	public function saveClient(Client $client): void;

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
	 * The user's grants that still hold an unexpired refresh token, newest expiry first. `expires`
	 * is when the grant's newest refresh token runs out, in unix seconds; `maxLevel` is the client's
	 * cap, null for none.
	 *
	 * @return list<array{grantId: string, clientId: string, expires: int, maxLevel: ?Level}>
	 */
	public function listUserGrants(string $userId, int $now): array;

	/**
	 * Caps every token of the grant, but only if it belongs to the user.
	 *
	 * @return bool false if the grant is unknown or another user's
	 */
	public function setGrantLevel(string $userId, string $grantId, Level $level): bool;

	/**
	 * Caps one token.
	 */
	public function setTokenLevel(string $hash, ?Level $level): void;

	/**
	 * Deletes the grant's tokens, but only if they belong to the user.
	 *
	 * @return int the number of tokens deleted: 0 if the grant is unknown or another user's
	 */
	public function deleteUserGrant(string $userId, string $grantId): int;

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
