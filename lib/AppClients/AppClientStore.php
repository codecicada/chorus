<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppClients;

use OCA\Chorus\Grants\Level;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The table of app-password clients.
 */
class AppClientStore implements IAppClientStore {
	public const TABLE = 'chorus_app_clients';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	public function find(int $tokenId): ?AppClient {
		$qb = $this->select();
		$qb->where($qb->expr()->eq('token_id', $qb->createNamedParameter($tokenId, IQueryBuilder::PARAM_INT)));
		return $this->fetch($qb)[0] ?? null;
	}

	public function add(AppClient $client): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values([
				'token_id' => $qb->createNamedParameter($client->tokenId, IQueryBuilder::PARAM_INT),
				'user_id' => $qb->createNamedParameter($client->userId),
				'name' => $qb->createNamedParameter($client->name),
				'last_used' => $qb->createNamedParameter($client->lastUsed, IQueryBuilder::PARAM_INT),
				'max_level' => $qb->createNamedParameter($client->maxLevel?->value),
			]);
		try {
			$qb->executeStatement();
		} catch (Exception $e) {
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
	}

	public function refresh(int $tokenId, string $name, int $lastUsed): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('name', $qb->createNamedParameter($name))
			->set('last_used', $qb->createNamedParameter($lastUsed, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('token_id', $qb->createNamedParameter($tokenId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function listUser(string $userId): array {
		$qb = $this->select();
		$qb->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($this->notRetired($qb))
			->orderBy('last_used', 'DESC')
			->addOrderBy('token_id', 'DESC');
		return $this->fetch($qb);
	}

	public function setLevel(string $userId, int $tokenId, Level $level): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('max_level', $qb->createNamedParameter($level->value))
			->where($qb->expr()->eq('token_id', $qb->createNamedParameter($tokenId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($this->notRetired($qb))
			->executeStatement();
		// The number of updated rows does not tell: some databases leave out rows that already had the level.
		$client = $this->find($tokenId);
		return $client !== null && $client->userId === $userId && $client->maxLevel !== Level::None;
	}

	public function retire(int $tokenId, int $now): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('max_level', $qb->createNamedParameter(Level::None->value))
			->set('last_used', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('token_id', $qb->createNamedParameter($tokenId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function deleteUser(string $userId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	public function deleteUnused(int $usedBefore, int $retiredBefore): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->isNull('max_level'))
			->andWhere($qb->expr()->lt('last_used', $qb->createNamedParameter($usedBefore, IQueryBuilder::PARAM_INT)))
			->executeStatement();
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('max_level', $qb->createNamedParameter(Level::None->value)))
			->andWhere($qb->expr()->lt('last_used', $qb->createNamedParameter($retiredBefore, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	private function notRetired(IQueryBuilder $qb): ICompositeExpression {
		return $qb->expr()->orX(
			$qb->expr()->isNull('max_level'),
			$qb->expr()->neq('max_level', $qb->createNamedParameter(Level::None->value)),
		);
	}

	private function select(): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		return $qb->select('token_id', 'user_id', 'name', 'last_used', 'max_level')->from(self::TABLE);
	}

	/**
	 * @return list<AppClient>
	 */
	private function fetch(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$clients = [];
		try {
			while (($row = $result->fetch()) !== false) {
				$clients[] = new AppClient(
					(int)$row['token_id'],
					(string)$row['user_id'],
					// Oracle stores an empty string as null.
					(string)$row['name'],
					(int)$row['last_used'],
					Level::storedCap($row['max_level'] === null ? null : (string)$row['max_level']),
				);
			}
		} finally {
			$result->closeCursor();
		}
		return $clients;
	}
}
