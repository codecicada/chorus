<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppClients;

use OCA\Chorus\Grants\Level;

/**
 * Stores the clients that sign in with an app password. A database error is always thrown: a
 * limit that cannot be read must not read as no limit.
 */
interface IAppClientStore {
	public function find(int $tokenId): ?AppClient;

	/**
	 * Adds the client unless another request added it first, whose row then stays as it is.
	 */
	public function add(AppClient $client): void;

	/**
	 * Updates the name and last use, never the limit.
	 */
	public function refresh(int $tokenId, string $name, int $lastUsed): void;

	/**
	 * The user's clients whose app password was not revoked, last used first.
	 *
	 * @return list<AppClient>
	 */
	public function listUser(string $userId): array;

	/**
	 * @return bool whether the user has such a client, its app password not revoked
	 */
	public function setLevel(string $userId, int $tokenId, Level $level): bool;

	/**
	 * Marks the client's app password as revoked: it is no longer listed and may do nothing.
	 */
	public function retire(int $tokenId, int $now): void;

	public function deleteUser(string $userId): void;

	/**
	 * Deletes clients without a limit last used before $usedBefore, and those retired before
	 * $retiredBefore. A client with a limit always stays.
	 */
	public function deleteUnused(int $usedBefore, int $retiredBefore): void;
}
