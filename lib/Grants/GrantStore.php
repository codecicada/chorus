<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCP\AppFramework\Db\TTransactional;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads and writes the table chorus_grants.
 */
class GrantStore {
	use TTransactional;

	public const TABLE = 'chorus_grants';

	/** Some databases refuse IN lists longer than this. */
	private const MAX_IN = 1000;

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * The grants that can apply to one user: their own, their groups' and the app defaults.
	 *
	 * @param list<string> $groupIds
	 * @return list<Grant>
	 */
	public function forUser(string $uid, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$expr = $qb->expr();
		$conditions = [
			$expr->andX(
				$expr->eq('target_type', $qb->createNamedParameter(Grant::TARGET_USER)),
				$expr->eq('target_id', $qb->createNamedParameter($uid)),
			),
			$expr->eq('target_type', $qb->createNamedParameter(Grant::TARGET_DEFAULT)),
		];
		foreach (array_chunk($groupIds, self::MAX_IN) as $chunk) {
			$conditions[] = $expr->andX(
				$expr->eq('target_type', $qb->createNamedParameter(Grant::TARGET_GROUP)),
				$expr->in('target_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)),
			);
		}
		$qb->select('target_type', 'target_id', 'app_id', 'level')
			->from(self::TABLE)
			->where($expr->orX(...$conditions));
		return $this->fetch($qb);
	}

	/**
	 * Every grant, or the grants of one app, sorted by app, target type and target id.
	 *
	 * @return list<Grant>
	 */
	public function list(?string $appId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('target_type', 'target_id', 'app_id', 'level')
			->from(self::TABLE)
			->orderBy('app_id')
			->addOrderBy('target_type')
			->addOrderBy('target_id');
		if ($appId !== null) {
			$qb->where($qb->expr()->eq('app_id', $qb->createNamedParameter($appId)));
		}
		return $this->fetch($qb);
	}

	/**
	 * Sets a grant, replacing the one the target already has on the app.
	 */
	public function set(string $targetType, ?string $targetId, string $appId, Level $level): void {
		$this->atomic(function () use ($targetType, $targetId, $appId, $level): void {
			$this->remove($targetType, $targetId, $appId);
			$qb = $this->db->getQueryBuilder();
			$qb->insert(self::TABLE)
				->values([
					'target_type' => $qb->createNamedParameter($targetType),
					'target_id' => $qb->createNamedParameter($targetId),
					'app_id' => $qb->createNamedParameter($appId),
					'level' => $qb->createNamedParameter($level->value),
				])
				->executeStatement();
		}, $this->db);
	}

	/**
	 * @return bool whether a grant was removed
	 */
	public function remove(string $targetType, ?string $targetId, string $appId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('target_type', $qb->createNamedParameter($targetType)))
			->andWhere($qb->expr()->eq('app_id', $qb->createNamedParameter($appId)));
		$this->whereTargetId($qb, $targetId);
		return $qb->executeStatement() > 0;
	}

	/**
	 * Moves a grant to another target id of the same type, keeping its app and level. The old row
	 * goes first, so a database that compares ids without letter case does not delete the new one.
	 */
	public function changeTargetId(Grant $grant, string $targetId): void {
		$this->atomic(function () use ($grant, $targetId): void {
			$this->remove($grant->targetType, $grant->targetId, $grant->appId);
			$this->set($grant->targetType, $targetId, $grant->appId, $grant->level);
		}, $this->db);
	}

	/**
	 * Removes every grant of a user or a group.
	 */
	public function removeTarget(string $targetType, string $targetId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('target_type', $qb->createNamedParameter($targetType)));
		$this->whereTargetId($qb, $targetId);
		$qb->executeStatement();
	}

	private function whereTargetId(IQueryBuilder $qb, ?string $targetId): void {
		$qb->andWhere($targetId === null
			? $qb->expr()->isNull('target_id')
			: $qb->expr()->eq('target_id', $qb->createNamedParameter($targetId)));
	}

	/**
	 * @return list<Grant>
	 */
	private function fetch(IQueryBuilder $qb): array {
		$grants = [];
		$result = $qb->executeQuery();
		try {
			while ($row = $result->fetch()) {
				$level = Level::tryFrom((string)$row['level']);
				$type = (string)$row['target_type'];
				// Rows the commands cannot write are ignored rather than guessed at.
				if ($level === null || !in_array($type, [Grant::TARGET_USER, Grant::TARGET_GROUP, Grant::TARGET_DEFAULT], true)) {
					continue;
				}
				$grants[] = new Grant(
					$type,
					$row['target_id'] === null ? null : (string)$row['target_id'],
					(string)$row['app_id'],
					$level,
				);
			}
		} finally {
			$result->closeCursor();
		}
		return $grants;
	}
}
