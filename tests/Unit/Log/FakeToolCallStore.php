<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Log;

use OCA\Chorus\Log\CallingClient;
use OCA\Chorus\Log\CallKind;
use OCA\Chorus\Log\Outcome;
use OCA\Chorus\Log\ToolCallStore;

/**
 * The log's table in memory, with the rows in the form page() returns them plus their user.
 */
class FakeToolCallStore extends ToolCallStore {
	/** @var list<array<string, mixed>> oldest first */
	public array $rows = [];
	public ?\Throwable $failure = null;
	public bool $inTransaction = false;
	public int $rollBacks = 0;
	public ?\Throwable $rollBackFailure = null;
	/** @var array<string, int> the limits keepNewest() was asked to apply, by kind of call */
	public array $keptNewest = [];

	public function __construct() {
	}

	public function inTransaction(): bool {
		return $this->inTransaction;
	}

	public function rollBackOpenTransaction(): void {
		$this->rollBacks++;
		if ($this->rollBackFailure !== null) {
			throw $this->rollBackFailure;
		}
		$this->inTransaction = false;
	}

	public function add(string $userId, int $time, CallingClient $client, string $tool, array $target, Outcome $outcome, CallKind $kind): int {
		if ($this->failure !== null) {
			throw $this->failure;
		}
		$this->rows[] = [
			'user' => $userId,
			'id' => count($this->rows) + 1,
			'time' => $time,
			'clientKind' => $client->kind,
			'clientRef' => $client->ref,
			'clientName' => $client->name,
			'tool' => $tool,
			'target' => $target === [] ? null : $target,
			'outcome' => $outcome->value,
			'kind' => $kind->value,
		];
		return count($this->rows);
	}

	public function finish(int $id, array $target, Outcome $outcome): void {
		if ($this->failure !== null) {
			throw $this->failure;
		}
		foreach ($this->rows as $i => $row) {
			if ($row['id'] === $id) {
				$this->rows[$i] = [...$row, 'target' => $target === [] ? null : $target, 'outcome' => $outcome->value];
			}
		}
	}

	public function page(string $userId, int $before, int $limit): array {
		$own = array_filter($this->rows, static fn (array $row): bool => $row['user'] === $userId && ($before === 0 || $row['id'] < $before));
		return array_map(static function (array $row): array {
			unset($row['user'], $row['kind']);
			return $row;
		}, array_slice(array_reverse($own), 0, $limit));
	}

	public function deleteUser(string $userId): int {
		return $this->keep(static fn (array $row): bool => $row['user'] !== $userId);
	}

	public function deleteBefore(int $time): int {
		return $this->keep(static fn (array $row): bool => $row['time'] >= $time);
	}

	public function keepNewest(CallKind $kind, int $count): int {
		$this->keptNewest[$kind->value] = $count;
		return 0;
	}

	private function keep(callable $wanted): int {
		$before = count($this->rows);
		$this->rows = array_values(array_filter($this->rows, $wanted));
		return $before - count($this->rows);
	}
}
