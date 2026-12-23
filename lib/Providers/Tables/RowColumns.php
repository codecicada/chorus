<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Tables;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Tables\Db\Column;
use OCA\Tables\Db\View;

/**
 * The columns of one table or view, and the keys that name them in a row's values.
 *
 * A key is the column's title. Titles can repeat in Tables, so a column whose title another column
 * of the same table or view has too is keyed "#<column id>" instead. So is one with an empty title
 * or a title that itself looks like such a key. A write may use "#<column id>" for any column.
 */
class RowColumns {
	private const ID_KEY = '/^#(\d+)$/';

	/** @var array<int, Column> column id => column, in display order */
	private array $columns = [];

	/** @var array<string, list<int>> "t:" . title => ids of the columns with it */
	private array $idsByTitle = [];

	/**
	 * @param list<Column> $columns the columns the user may see
	 * @param ?View $view the view they were read through, if any
	 */
	public function __construct(
		array $columns,
		private ?View $view,
	) {
		if ($view !== null) {
			$order = array_flip($view->getColumnsArray());
			usort($columns, static fn (Column $a, Column $b): int => ($order[$a->getId()] ?? PHP_INT_MAX) <=> ($order[$b->getId()] ?? PHP_INT_MAX));
		}
		foreach ($columns as $column) {
			$this->columns[$column->getId()] = $column;
			// The prefix keeps PHP from turning a title such as "2024" into an integer key.
			$this->idsByTitle['t:' . $column->getTitle()][] = $column->getId();
		}
	}

	/**
	 * @return array<int, Column>
	 */
	public function all(): array {
		return $this->columns;
	}

	/** The key of a column in the values this provider returns. */
	public function key(Column $column): string {
		$title = (string)$column->getTitle();
		$unique = count($this->idsByTitle['t:' . $title] ?? []) === 1;
		return $unique && $title !== '' && preg_match(self::ID_KEY, $title) !== 1 ? $title : '#' . $column->getId();
	}

	/** The column a client names in a write, by title or by "#<column id>". */
	public function find(string $key): Column {
		if (preg_match(self::ID_KEY, $key, $match) === 1) {
			return $this->columns[(int)$match[1]] ?? throw new InvalidToolArgumentException('Not found: column ' . $key);
		}
		$ids = $this->idsByTitle['t:' . $key] ?? [];
		if ($ids === []) {
			throw new InvalidToolArgumentException('Not found: column "' . $key . '"');
		}
		if (count($ids) > 1) {
			throw new InvalidToolArgumentException('Column title "' . $key . '" is ambiguous: use one of ' . implode(', ', array_map(static fn (int $id): string => '#' . $id, $ids)));
		}
		return $this->columns[$ids[0]];
	}

	/** Names a column in an error message. */
	public static function label(Column $column): string {
		return 'Column "' . $column->getTitle() . '" (#' . $column->getId() . ')';
	}

	/** Whether the view shows the column but does not let its values change. */
	public function isReadOnly(Column $column): bool {
		return $this->view?->findColumnSettingsForColumn($column->getId())?->isReadonly() ?? false;
	}

	/** Whether the column, or the view it is seen through, demands a value. */
	public function isMandatory(Column $column): bool {
		return (bool)$column->getMandatory() || ($this->view?->findColumnSettingsForColumn($column->getId())?->isMandatory() ?? false);
	}

	/**
	 * Whether the user may see a row's author or dates. A table shows them all; a view only those
	 * it has among its columns, where Tables stores them under negative ids.
	 */
	public function showsMeta(int $metaColumnId): bool {
		return $this->view === null || in_array($metaColumnId, $this->view->getColumnIds(), true);
	}
}
