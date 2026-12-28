<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The table of logged tool calls. Every query filters on an indexed column.
 */
class ToolCallStore {
	public const TABLE = 'chorus_tool_calls';

	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * Whether a transaction is open: an entry added now goes when it is rolled back.
	 */
	public function inTransaction(): bool {
		return $this->db->inTransaction();
	}

	/**
	 * Rolls back every level of an open transaction.
	 */
	public function rollBackOpenTransaction(): void {
		while ($this->db->inTransaction()) {
			$this->db->rollBack();
		}
	}

	/**
	 * @param array<string, int|bool|string|list<int|bool|string>> $target
	 * @return int the entry's id, for finish()
	 */
	public function add(string $userId, int $time, CallingClient $client, string $tool, array $target, Outcome $outcome, CallKind $kind): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values([
				'user_id' => $qb->createNamedParameter($userId),
				'called_at' => $qb->createNamedParameter($time, IQueryBuilder::PARAM_INT),
				'client_kind' => $qb->createNamedParameter($client->kind),
				'client_ref' => $qb->createNamedParameter($client->ref),
				'client_name' => $qb->createNamedParameter($client->name),
				'tool' => $qb->createNamedParameter($tool),
				'target' => $qb->createNamedParameter(self::encode($target)),
				'outcome' => $qb->createNamedParameter($outcome->value),
				'call_kind' => $qb->createNamedParameter($kind->value),
			])
			->executeStatement();
		return $qb->getLastInsertId();
	}

	/**
	 * Gives an entry its outcome. The target is written again, since a call that ends as invalid has none.
	 *
	 * @param array<string, int|bool|string|list<int|bool|string>> $target
	 */
	public function finish(int $id, array $target, Outcome $outcome): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('target', $qb->createNamedParameter(self::encode($target)))
			->set('outcome', $qb->createNamedParameter($outcome->value))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * @param array<string, int|bool|string|list<int|bool|string>> $target
	 */
	private static function encode(array $target): ?string {
		return $target === [] ? null : json_encode($target, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * A user's newest entries first.
	 *
	 * @param int $before only entries with a lower id; 0 for the newest
	 * @return list<array{id: int, time: int, clientKind: string, clientRef: ?string, clientName: ?string, tool: string, target: ?array<string, mixed>, outcome: string}>
	 */
	public function page(string $userId, int $before, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'called_at', 'client_kind', 'client_ref', 'client_name', 'tool', 'target', 'outcome')
			->from(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('id', 'DESC')
			->setMaxResults($limit);
		if ($before > 0) {
			$qb->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($before, IQueryBuilder::PARAM_INT)));
		}
		$entries = [];
		$result = $qb->executeQuery();
		try {
			while (is_array($row = $result->fetch())) {
				$target = $row['target'] === null ? null : json_decode((string)$row['target'], true);
				$entries[] = [
					'id' => (int)$row['id'],
					'time' => (int)$row['called_at'],
					'clientKind' => (string)$row['client_kind'],
					'clientRef' => $row['client_ref'] === null ? null : (string)$row['client_ref'],
					'clientName' => $row['client_name'] === null ? null : (string)$row['client_name'],
					'tool' => (string)$row['tool'],
					'target' => is_array($target) ? $target : null,
					'outcome' => (string)$row['outcome'],
				];
			}
		} finally {
			$result->closeCursor();
		}
		return $entries;
	}

	public function deleteUser(string $userId): int {
		$qb = $this->db->getQueryBuilder();
		return $qb->delete(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	/**
	 * Deletes the entries of calls before this time.
	 */
	public function deleteBefore(int $time): int {
		$qb = $this->db->getQueryBuilder();
		return $qb->delete(self::TABLE)
			->where($qb->expr()->lt('called_at', $qb->createNamedParameter($time, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * Deletes the entries of this kind of call beyond the newest $count of each client of each user.
	 */
	public function keepNewest(CallKind $kind, int $count): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('user_id', 'client_kind', 'client_ref')
			->from(self::TABLE)
			->where($qb->expr()->eq('call_kind', $qb->createNamedParameter($kind->value)))
			->groupBy('user_id', 'client_kind', 'client_ref')
			->having($qb->expr()->gt($qb->func()->count('id'), $qb->createNamedParameter($count, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$clients = [];
		try {
			while (is_array($row = $result->fetch())) {
				$clients[] = [(string)$row['user_id'], (string)$row['client_kind'], $row['client_ref'] === null ? null : (string)$row['client_ref']];
			}
		} finally {
			$result->closeCursor();
		}

		$deleted = 0;
		foreach ($clients as [$userId, $clientKind, $clientRef]) {
			$oldest = $this->nthNewest($userId, $clientKind, $clientRef, $kind, $count);
			if ($oldest === null) {
				continue;
			}
			$qb = $this->db->getQueryBuilder();
			$deleted += $qb->delete(self::TABLE)
				->where($this->ofClient($qb, $userId, $clientKind, $clientRef, $kind))
				->andWhere($qb->expr()->lt('id', $qb->createNamedParameter($oldest, IQueryBuilder::PARAM_INT)))
				->executeStatement();
		}
		return $deleted;
	}

	private function nthNewest(string $userId, string $clientKind, ?string $clientRef, CallKind $kind, int $n): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from(self::TABLE)
			->where($this->ofClient($qb, $userId, $clientKind, $clientRef, $kind))
			->orderBy('id', 'DESC')
			->setFirstResult($n - 1)
			->setMaxResults(1);
		$result = $qb->executeQuery();
		try {
			$id = $result->fetchOne();
		} finally {
			$result->closeCursor();
		}
		return $id === false ? null : (int)$id;
	}

	/**
	 * One client's entries of one kind. A client without a reference is matched as such: in SQL, a
	 * comparison with null is never true.
	 */
	private function ofClient(IQueryBuilder $qb, string $userId, string $clientKind, ?string $clientRef, CallKind $kind): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq('user_id', $qb->createNamedParameter($userId)),
			$qb->expr()->eq('client_kind', $qb->createNamedParameter($clientKind)),
			$clientRef === null ? $qb->expr()->isNull('client_ref') : $qb->expr()->eq('client_ref', $qb->createNamedParameter($clientRef)),
			$qb->expr()->eq('call_kind', $qb->createNamedParameter($kind->value)),
		);
	}
}
