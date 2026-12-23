<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCA\Chorus\Grants\Level;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The OAuth tables. Every query filters on an indexed column.
 */
class OAuthStore implements IOAuthStore {
	public const CLIENTS = 'chorus_oauth_clients';
	public const CODES = 'chorus_oauth_codes';
	public const TOKENS = 'chorus_oauth_tokens';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function addClient(Client $client): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::CLIENTS)
			->values([
				'client_id' => $qb->createNamedParameter($client->clientId),
				'client_name' => $qb->createNamedParameter($client->name),
				'redirect_uris' => $qb->createNamedParameter(json_encode($client->redirectUris, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
				'created_at' => $qb->createNamedParameter($client->createdAt, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	public function saveClient(Client $client): void {
		$qb = $this->db->getQueryBuilder();
		$updated = $qb->update(self::CLIENTS)
			->set('client_name', $qb->createNamedParameter($client->name))
			->set('redirect_uris', $qb->createNamedParameter(json_encode($client->redirectUris, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)))
			->set('created_at', $qb->createNamedParameter($client->createdAt, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($client->clientId)))
			->executeStatement();
		if ($updated > 0) {
			return;
		}
		try {
			$this->addClient($client);
		} catch (Exception $e) {
			// Another request stored the same client first; this one's copy is as fresh.
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}

	public function findClient(string $clientId): ?Client {
		$qb = $this->db->getQueryBuilder();
		$qb->select('client_id', 'client_name', 'redirect_uris', 'created_at')
			->from(self::CLIENTS)
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)));
		$row = $this->one($qb);
		if ($row === null) {
			return null;
		}
		$uris = json_decode((string)$row['redirect_uris'], true);
		return new Client(
			(string)$row['client_id'],
			(string)$row['client_name'],
			is_array($uris) ? array_values(array_filter($uris, 'is_string')) : [],
			(int)$row['created_at'],
		);
	}

	public function addCode(Code $code): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::CODES)
			->values([
				'code_hash' => $qb->createNamedParameter($code->hash),
				'client_id' => $qb->createNamedParameter($code->clientId),
				'user_id' => $qb->createNamedParameter($code->userId),
				'redirect_uri' => $qb->createNamedParameter($code->redirectUri),
				'code_challenge' => $qb->createNamedParameter($code->codeChallenge),
				'expires_at' => $qb->createNamedParameter($code->expiresAt, IQueryBuilder::PARAM_INT),
				'max_level' => $qb->createNamedParameter($code->maxLevel?->value),
			])
			->executeStatement();
	}

	public function takeCode(string $hash): ?Code {
		$qb = $this->db->getQueryBuilder();
		$qb->select('code_hash', 'client_id', 'user_id', 'redirect_uri', 'code_challenge', 'expires_at', 'max_level')
			->from(self::CODES)
			->where($qb->expr()->eq('code_hash', $qb->createNamedParameter($hash)));
		$row = $this->one($qb);
		if ($row === null) {
			return null;
		}
		// Whoever deletes the row owns the code, so two requests cannot both exchange it.
		$delete = $this->db->getQueryBuilder();
		$delete->delete(self::CODES)
			->where($delete->expr()->eq('code_hash', $delete->createNamedParameter($hash)));
		if ($delete->executeStatement() !== 1) {
			return null;
		}
		return new Code(
			(string)$row['code_hash'],
			(string)$row['client_id'],
			(string)$row['user_id'],
			(string)$row['redirect_uri'],
			(string)$row['code_challenge'],
			(int)$row['expires_at'],
			self::maxLevel($row),
		);
	}

	public function addToken(Token $token): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TOKENS)
			->values([
				'token_hash' => $qb->createNamedParameter($token->hash),
				'kind' => $qb->createNamedParameter($token->kind),
				'grant_id' => $qb->createNamedParameter($token->grantId),
				'client_id' => $qb->createNamedParameter($token->clientId),
				'user_id' => $qb->createNamedParameter($token->userId),
				'expires_at' => $qb->createNamedParameter($token->expiresAt, IQueryBuilder::PARAM_INT),
				'used' => $qb->createNamedParameter($token->used, IQueryBuilder::PARAM_BOOL),
				'max_level' => $qb->createNamedParameter($token->maxLevel?->value),
			])
			->executeStatement();
	}

	public function findToken(string $hash): ?Token {
		$qb = $this->db->getQueryBuilder();
		$qb->select('token_hash', 'kind', 'grant_id', 'client_id', 'user_id', 'expires_at', 'used', 'max_level')
			->from(self::TOKENS)
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($hash)));
		$row = $this->one($qb);
		if ($row === null) {
			return null;
		}
		return new Token(
			(string)$row['token_hash'],
			(string)$row['kind'],
			(string)$row['grant_id'],
			(string)$row['client_id'],
			(string)$row['user_id'],
			(int)$row['expires_at'],
			(bool)$row['used'],
			self::maxLevel($row),
		);
	}

	public function markUsed(string $hash): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TOKENS)
			->set('used', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($hash)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->eq('used', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)),
				$qb->expr()->isNull('used'),
			));
		return $qb->executeStatement() === 1;
	}

	public function deleteGrant(string $grantId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TOKENS)
			->where($qb->expr()->eq('grant_id', $qb->createNamedParameter($grantId)))
			->executeStatement();
	}

	public function listUserGrants(string $userId, int $now): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('grant_id', 'client_id')
			->selectAlias($qb->func()->max('expires_at'), 'expires')
			// Every token of a grant has the same level.
			->selectAlias($qb->func()->max('max_level'), 'max_level')
			->from(self::TOKENS)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('kind', $qb->createNamedParameter(Token::REFRESH)))
			->andWhere($qb->expr()->gte('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->groupBy('grant_id', 'client_id');
		$result = $qb->executeQuery();
		$grants = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$grants[] = [
					'grantId' => (string)$row['grant_id'],
					'clientId' => (string)$row['client_id'],
					'expires' => (int)$row['expires'],
					'maxLevel' => self::maxLevel($row),
				];
			}
		} finally {
			$result->closeCursor();
		}
		usort($grants, static fn (array $a, array $b): int => $b['expires'] <=> $a['expires'] ?: strcmp($a['grantId'], $b['grantId']));
		return $grants;
	}

	public function setGrantLevel(string $userId, string $grantId, Level $level): bool {
		// Again until nothing is left to change: a refresh may store new tokens with the old level
		// while the update runs, and a database may not show the update rows added after it began.
		// A refresh that stores them later still sees the new level on the token it used (TokenService).
		do {
			$qb = $this->db->getQueryBuilder();
			$changed = $qb->update(self::TOKENS)
				->set('max_level', $qb->createNamedParameter($level->value))
				->where($qb->expr()->eq('grant_id', $qb->createNamedParameter($grantId)))
				->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->orX(
					$qb->expr()->isNull('max_level'),
					$qb->expr()->neq('max_level', $qb->createNamedParameter($level->value)),
				))
				->executeStatement();
		} while ($changed > 0);

		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(self::TOKENS)
			->where($qb->expr()->eq('grant_id', $qb->createNamedParameter($grantId)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->setMaxResults(1);
		return $this->one($qb) !== null;
	}

	public function setTokenLevel(string $hash, ?Level $level): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TOKENS)
			->set('max_level', $qb->createNamedParameter($level?->value))
			->where($qb->expr()->eq('token_hash', $qb->createNamedParameter($hash)))
			->executeStatement();
	}

	public function deleteUserGrant(string $userId, string $grantId): int {
		$qb = $this->db->getQueryBuilder();
		return $qb->delete(self::TOKENS)
			->where($qb->expr()->eq('grant_id', $qb->createNamedParameter($grantId)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	public function deleteUser(string $userId): int {
		$deleted = 0;
		foreach ([self::CODES, self::TOKENS] as $table) {
			$qb = $this->db->getQueryBuilder();
			$deleted += $qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->executeStatement();
		}
		return $deleted;
	}

	public function deleteExpired(int $now, int $createdBefore): int {
		$deleted = 0;
		foreach ([self::CODES, self::TOKENS] as $table) {
			$qb = $this->db->getQueryBuilder();
			$deleted += $qb->delete($table)
				->where($qb->expr()->lt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
				->executeStatement();
		}

		// Old clients with nothing left: no code and no token refers to them.
		$qb = $this->db->getQueryBuilder();
		$qb->select('client_id')
			->from(self::CLIENTS)
			->where($qb->expr()->lt('created_at', $qb->createNamedParameter($createdBefore, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$candidates = [];
		try {
			while (($clientId = $result->fetchOne()) !== false) {
				$candidates[] = (string)$clientId;
			}
		} finally {
			$result->closeCursor();
		}
		foreach ($candidates as $clientId) {
			if ($this->isReferenced($clientId)) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$deleted += $qb->delete(self::CLIENTS)
				->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
				->executeStatement();
		}
		return $deleted;
	}

	private function isReferenced(string $clientId): bool {
		foreach ([self::CODES, self::TOKENS] as $table) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id')
				->from($table)
				->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
				->setMaxResults(1);
			if ($this->one($qb) !== null) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private static function maxLevel(array $row): ?Level {
		return Level::storedCap($row['max_level'] === null ? null : (string)$row['max_level']);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function one(IQueryBuilder $qb): ?array {
		$result = $qb->executeQuery();
		try {
			$row = $result->fetch();
		} finally {
			$result->closeCursor();
		}
		return is_array($row) ? $row : null;
	}
}
