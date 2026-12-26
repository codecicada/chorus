<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Tables;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Tables\Db\Column;
use OCA\Tables\Db\Row2;
use OCA\Tables\Db\Table;
use OCA\Tables\Db\View;
use OCA\Tables\Errors\BadRequestError;
use OCA\Tables\Errors\NotFoundError;
use OCA\Tables\Errors\PermissionError;
use OCA\Tables\Service\ColumnService;
use OCA\Tables\Service\PermissionsService;
use OCA\Tables\Service\RowService;
use OCA\Tables\Service\TableService;
use OCA\Tables\Service\ViewService;
use OCP\IDateTimeZone;

/**
 * Rows of the Tables app, in tables and in views.
 *
 * Tables has no OCP API for rows, so this calls the app's internal OCA\Tables\Service\TableService,
 * ViewService, ColumnService, RowService and PermissionsService (written against Tables 2.5.0).
 * Those services report many failures, a refusal included, as one InternalError, so every tool asks
 * PermissionsService first and always names the user. Through a view, RowService keeps to the
 * view's rows and columns. RowService::find() and delete() through a view also check the user
 * Tables was built with, which SignIn puts into the session for a token sign-in too. Chorus builds
 * this provider only for users with Tables enabled, so these classes are always there when it runs.
 */
class TablesToolProvider implements IToolProvider {
	private const TABLE = 'table';
	private const VIEW = 'view';
	private const DEFAULT_ROWS = 50;
	private const MAX_ROWS = 200;
	/** A page of rows ends early once its JSON is larger than this. */
	private const MAX_BYTES = 1024 * 1024;

	public function __construct(
		private TableService $tables,
		private ViewService $views,
		private ColumnService $columns,
		private RowService $rows,
		private PermissionsService $permissions,
		private CellValues $cells,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$source = [
			'tableId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Table id from tables_list_tables. Pass this or viewId.'],
			'viewId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'View id from tables_list_tables. Pass this or tableId.'],
		];
		$rowId = ['type' => 'integer', 'minimum' => 1, 'description' => 'Row id from tables_list_rows.'];
		$values = ['type' => 'object', 'description' => 'Values by column title, or by "#<column id>", which a repeated title needs. '
			. 'Text: a string. Link: an http(s) URL or {"title", "url"}. Number: a number; progress 0 to 100, stars 0 to 5. '
			. 'Date and time: "YYYY-MM-DD HH:MM", "YYYY-MM-DD" or "HH:MM", as the column\'s type says. Selection: an option id or label; '
			. 'selection/multi: a list of them; selection/check: true or false. Usergroup: a list of {"type": "user", "group" or "team", "id"}. null empties a value.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];
		$rowText = ['columns[].title', 'values'];

		return [
			new ToolDefinition(
				'list_tables', 'List tables and views',
				'List the tables and views the user can open in Tables, with what the user may do with the rows of each. A view shows some rows and columns of a table; a user may have a view without its table.',
				$object([], []),
				readOnly: true,
				untrusted: ['items[].title', 'items[].emoji', 'items[].description'],
			),
			new ToolDefinition(
				'list_columns', 'List columns',
				'List the columns of a table or view, with the type, limits and options that values must match. key names the column in the values of a row.',
				$object($source, []),
				readOnly: true,
				untrusted: ['items[].key', 'items[].title', 'items[].description', 'items[].default', 'items[].prefix', 'items[].suffix', 'items[].options'],
				loggedArguments: ['tableId', 'viewId'],
			),
			new ToolDefinition(
				'list_rows', 'List rows',
				'List the rows of a table or view, in its own order. Each row has its values by column title, or by "#<column id>" when a title repeats; columns gives the id of each. If nextOffset is not null, pass it as offset for more rows.',
				$object($source + [
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_ROWS, 'description' => 'Most rows to return. Default ' . self::DEFAULT_ROWS . '.'],
					'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Rows to skip. Default 0.'],
				], []),
				readOnly: true,
				untrusted: ['columns[].title', 'items[].values'],
				loggedArguments: ['tableId', 'viewId'],
			),
			new ToolDefinition(
				'create_row', 'Create a row',
				'Add a row to a table or view. Columns left out stay empty. A row added to a view shows there only if it matches the view\'s filter.',
				$object($source + ['values' => $values], ['values']),
				destructive: false,
				openWorld: false,
				untrusted: $rowText,
				loggedArguments: ['tableId', 'viewId'],
			),
			new ToolDefinition(
				'update_row', 'Update a row',
				'Replace values of a row. Columns left out keep their value.',
				$object($source + ['rowId' => $rowId, 'values' => $values], ['rowId', 'values']),
				destructive: true, idempotent: true,
				openWorld: false,
				untrusted: $rowText,
				loggedArguments: ['tableId', 'viewId', 'rowId'],
			),
			new ToolDefinition(
				'delete_row', 'Delete a row',
				'Delete a row of a table. Through a view this deletes it from the table too. Tables has no trash.',
				$object($source + ['rowId' => $rowId], ['rowId']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['tableId', 'viewId', 'rowId'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		if ($name === 'list_tables') {
			return $this->listTables($userId);
		}
		if (!in_array($name, ['list_columns', 'list_rows', 'create_row', 'update_row', 'delete_row'], true)) {
			throw new InvalidToolArgumentException('Unknown tool: ' . $name);
		}
		$source = $this->source($arguments, $userId);
		return match ($name) {
			'list_columns' => $this->listColumns($userId, $source),
			'list_rows' => $this->listRows($userId, $source, $arguments),
			'create_row' => $this->createRow($userId, $source, $arguments),
			'update_row' => $this->updateRow($userId, $source, $arguments),
			'delete_row' => $this->deleteRow($userId, $source, self::int($arguments, 'rowId', 1)),
		};
	}

	private function listTables(string $userId): ToolResult {
		$items = [];
		$views = [];
		$tableIds = [];
		// Without createTutorial: false, a user without tables would get a tutorial table created.
		foreach ($this->tables->findAll($userId, skipTableEnhancement: true, createTutorial: false) as $table) {
			if ($table->isFederated()) {
				continue;
			}
			$tableIds[$table->getId()] = true;
			$items[] = $this->sourceFields($userId, self::TABLE, $table) + ['archived' => (bool)$table->getArchived()];
			// Tables lists a table's views only for someone who manages it.
			if ($this->permissions->canManageTable($table, $userId)) {
				foreach ($this->views->findAll($table, $userId) as $view) {
					$views[$view->getId()] = $view;
				}
			}
		}
		foreach ($this->views->findSharedViewsWithMe($userId) as $view) {
			$views[$view->getId()] ??= $view;
		}
		foreach ($views as $view) {
			// Tables does not open a view for someone who may add rows to it but not read it.
			if (!$view->isFederated() && $this->may('read', $userId, $view)) {
				$items[] = $this->sourceFields($userId, self::VIEW, $view)
					+ ['tableId' => isset($tableIds[$view->getTableId()]) ? $view->getTableId() : null];
			}
		}
		return ToolResult::list($items);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function sourceFields(string $userId, string $type, Table|View $element): array {
		return [
			'type' => $type,
			'id' => $element->getId(),
			'title' => $element->getTitle(),
			'emoji' => $element->getEmoji() ?: null,
			'description' => $element->getDescription() ?: null,
			'owner' => $element->getOwnership(),
			'canRead' => $this->may('read', $userId, $element),
			'canCreate' => $this->may('create', $userId, $element),
			'canUpdate' => $this->may('update', $userId, $element),
			'canDelete' => $this->may('delete', $userId, $element),
		];
	}

	private function listColumns(string $userId, Table|View $source): ToolResult {
		$columns = $this->columns($userId, $source);
		return ToolResult::list(array_map(static fn (Column $column): array => self::columnFields($columns, $column), $columns->all()));
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function columnFields(RowColumns $columns, Column $column): array {
		$fields = [
			'id' => $column->getId(),
			'key' => $columns->key($column),
			'title' => $column->getTitle(),
			'type' => CellValues::kind($column),
			'description' => $column->getDescription() ?: null,
			'mandatory' => $columns->isMandatory($column),
			'writable' => CellValues::isWritable($column) && !$columns->isReadOnly($column),
		];
		return $fields + match ($column->getType()) {
			Column::TYPE_TEXT => [
				'default' => $column->getTextDefault(),
				'maxLength' => $column->getTextMaxLength(),
				'unique' => (bool)$column->getTextUnique(),
			],
			Column::TYPE_NUMBER => [
				'default' => $column->getNumberDefault(),
				'min' => $column->getNumberMin(),
				'max' => $column->getNumberMax(),
				'decimals' => (int)$column->getNumberDecimals(),
				'prefix' => $column->getNumberPrefix() ?: null,
				'suffix' => $column->getNumberSuffix() ?: null,
			],
			Column::TYPE_DATETIME => ['default' => $column->getDatetimeDefault() ?: null],
			Column::TYPE_SELECTION => [
				'default' => json_decode((string)$column->getSelectionDefault(), true),
				'options' => array_map(static fn (array $option): array => ['id' => $option['id'], 'label' => $option['label']], $column->getSelectionOptionsArray() ?? []),
			],
			Column::TYPE_USERGROUP => [
				'multiple' => (bool)$column->getUsergroupMultipleItems(),
				'users' => (bool)$column->getUsergroupSelectUsers(),
				'groups' => (bool)$column->getUsergroupSelectGroups(),
				'teams' => (bool)$column->getUsergroupSelectTeams(),
			],
			default => [],
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listRows(string $userId, Table|View $source, array $arguments): ToolResult {
		$this->demand('read', $userId, $source);
		$limit = isset($arguments['limit']) ? self::int($arguments, 'limit', 1, self::MAX_ROWS) : self::DEFAULT_ROWS;
		$offset = isset($arguments['offset']) ? self::int($arguments, 'offset', 0) : 0;
		$columns = $this->columns($userId, $source);
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		// One row more than asked tells whether there is a next page.
		$rows = $source instanceof View
			? $this->rows->findAllByView($source->getId(), $userId, $limit + 1, $offset)
			: $this->rows->findAllByTable($source->getId(), $userId, $limit + 1, $offset);
		$items = [];
		$bytes = 0;
		foreach (array_slice($rows, 0, $limit) as $row) {
			$item = $this->rowFields($columns, $row) + self::metaFields($columns, $row, $zone);
			$bytes += strlen(json_encode($item, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
			if ($items !== [] && $bytes > self::MAX_BYTES) {
				break;
			}
			$items[] = $item;
		}
		return ToolResult::data([
			'columns' => self::columnIds($columns),
			'items' => $items,
			'nextOffset' => count($items) < count($rows) ? $offset + count($items) : null,
		]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function createRow(string $userId, Table|View $source, array $arguments): ToolResult {
		$this->demand('create', $userId, $source);
		$columns = $this->columns($userId, $source);
		// A null adds nothing to a new row, and Tables would hold it against a column of unique texts.
		$values = array_filter($this->values($columns, $arguments), static fn (array $entry): bool => !$entry['isNull']);
		foreach ($columns->all() as $id => $column) {
			if (!isset($values[$id]) && $columns->isMandatory($column)) {
				throw new InvalidToolArgumentException(RowColumns::label($column) . ' is mandatory and has no value');
			}
		}
		$row = $this->write('create', $source, fn (): Row2 => $this->rows->create(
			$source instanceof Table ? $source->getId() : null,
			$source instanceof View ? $source->getId() : null,
			self::cells($values),
			$userId,
		));
		return ToolResult::data(['columns' => self::columnIds($columns)] + $this->rowFields($columns, $row));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function updateRow(string $userId, Table|View $source, array $arguments): ToolResult {
		$rowId = self::int($arguments, 'rowId', 1);
		$this->demand('read', $userId, $source);
		$this->demand('update', $userId, $source);
		$this->demandRow($userId, $source, $rowId);
		$columns = $this->columns($userId, $source);
		$values = $this->values($columns, $arguments);
		$row = $this->write('update', $source, fn (): Row2 => $this->rows->updateSet(
			$rowId,
			$source instanceof View ? $source->getId() : null,
			self::cells($values),
			$userId,
			$source instanceof Table ? $source->getId() : null,
		));
		$stored = array_column($row->getData() ?? [], 'value', 'columnId');
		$unsaved = [];
		foreach ($values as $id => $entry) {
			$column = $columns->all()[$id];
			if (!$this->cells->isSaved($column, $stored[$id] ?? null, $entry['value'])) {
				$unsaved[] = RowColumns::label($column);
			}
		}
		if ($unsaved !== []) {
			return ToolResult::error('Row ' . $rowId . ' keeps the old value of ' . implode(', ', $unsaved)
				. ': Tables takes the new value as equal to it. Set another value first, then this one. Other values were saved.');
		}
		return ToolResult::data(['columns' => self::columnIds($columns)] + $this->rowFields($columns, $row));
	}

	private function deleteRow(string $userId, Table|View $source, int $rowId): ToolResult {
		$this->demand('read', $userId, $source);
		$this->demand('delete', $userId, $source);
		$this->demandRow($userId, $source, $rowId);
		$this->write('delete', $source, fn (): Row2 => $this->rows->delete(
			$rowId,
			$source instanceof View ? $source->getId() : null,
			$userId,
			$source instanceof Table ? $source->getId() : null,
		));
		return ToolResult::data(['deleted' => $rowId]);
	}

	/**
	 * The table or view the arguments name. One the user cannot open gives the same error as one
	 * that does not exist.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function source(array $arguments, string $userId): Table|View {
		if (isset($arguments['tableId']) === isset($arguments['viewId'])) {
			throw new InvalidToolArgumentException('Pass either tableId or viewId');
		}
		$isView = isset($arguments['viewId']);
		$id = self::int($arguments, $isView ? 'viewId' : 'tableId', 1);
		$notFound = new InvalidToolArgumentException('Not found: ' . ($isView ? self::VIEW : self::TABLE) . ' ' . $id);
		if (!($isView ? $this->permissions->canReadColumnsByViewId($id, $userId) : $this->permissions->canReadColumnsByTableId($id, $userId))) {
			throw $notFound;
		}
		try {
			$source = $isView ? $this->views->find($id, true, $userId) : $this->tables->find($id, true, $userId);
		} catch (NotFoundError|PermissionError) {
			throw $notFound;
		}
		if ($source->isFederated()) {
			throw new InvalidToolArgumentException('Not supported: ' . self::name($source) . ' is shared from another server');
		}
		return $source;
	}

	private function columns(string $userId, Table|View $source): RowColumns {
		return $source instanceof View
			? new RowColumns($this->columns->findAllByView($source->getId(), $userId), $source)
			: new RowColumns($this->columns->findAllByTable($source->getId(), $userId), null);
	}

	private static function name(Table|View $source): string {
		return ($source instanceof View ? self::VIEW : self::TABLE) . ' ' . $source->getId();
	}

	/**
	 * @param 'read'|'create'|'update'|'delete' $right
	 */
	private function may(string $right, string $userId, Table|View $source): bool {
		$isView = $source instanceof View;
		$id = $source->getId();
		return match ($right) {
			'read' => $this->permissions->canReadRowsByElementId($id, $isView ? self::VIEW : self::TABLE, $userId),
			'create' => $this->permissions->canCreateRows($source, $isView ? self::VIEW : self::TABLE, $userId),
			'update' => $isView ? $this->permissions->canUpdateRowsByViewId($id, $userId) : $this->permissions->canUpdateRowsByTableId($id, $userId),
			'delete' => $isView ? $this->permissions->canDeleteRowsByViewId($id, $userId) : $this->permissions->canDeleteRowsByTableId($id, $userId),
		};
	}

	/**
	 * @param 'read'|'create'|'update'|'delete' $right
	 */
	private function demand(string $right, string $userId, Table|View $source): void {
		if (!$this->may($right, $userId, $source)) {
			throw self::notPermitted($right, $source);
		}
	}

	private static function notPermitted(string $right, Table|View $source): InvalidToolArgumentException {
		return new InvalidToolArgumentException('Not permitted: ' . $right . ' rows in ' . self::name($source));
	}

	/**
	 * Refuses a row that is not in the table, or not among the rows the view shows this user.
	 * RowService would answer both with an InternalError.
	 */
	private function demandRow(string $userId, Table|View $source, int $rowId): void {
		try {
			$found = $source instanceof View
				? $this->rows->isRowInViewPresent($rowId, $source->getId(), $userId)
				: $this->rows->find($rowId)->getTableId() === $source->getId();
		} catch (NotFoundError|PermissionError) {
			$found = false;
		}
		if (!$found) {
			throw new InvalidToolArgumentException('Not found: row ' . $rowId . ' in ' . self::name($source));
		}
	}

	/**
	 * Runs a write that the checks above allow, and passes on what Tables itself still refuses,
	 * such as a value that must be unique or a team the user cannot see.
	 *
	 * @param 'create'|'update'|'delete' $right
	 * @param \Closure(): Row2 $write
	 */
	private function write(string $right, Table|View $source, \Closure $write): Row2 {
		try {
			return $write();
		} catch (BadRequestError $e) {
			throw new InvalidToolArgumentException('Tables refused the values: ' . $e->getMessage());
		} catch (PermissionError) {
			throw self::notPermitted($right, $source);
		}
	}

	/**
	 * The checked values of a write by column id, each in the form RowService takes.
	 *
	 * @param array<string, mixed> $arguments
	 * @return array<int, array{isNull: bool, value: mixed}>
	 */
	private function values(RowColumns $columns, array $arguments): array {
		$values = $arguments['values'] ?? null;
		if (!is_array($values)) {
			throw new InvalidToolArgumentException($values === null ? 'Missing required argument: values' : 'values must be an object');
		}
		if ($values === []) {
			throw new InvalidToolArgumentException('values must name at least one column');
		}
		$entries = [];
		foreach ($values as $key => $value) {
			$column = $columns->find((string)$key);
			$id = $column->getId();
			if (isset($entries[$id])) {
				throw new InvalidToolArgumentException(RowColumns::label($column) . ' is named twice');
			}
			// RowService would skip the value without an error.
			if ($columns->isReadOnly($column)) {
				throw new InvalidToolArgumentException(RowColumns::label($column) . ' is read-only in this view');
			}
			$entries[$id] = ['isNull' => $value === null, 'value' => $this->cells->write($column, $value, $columns->isMandatory($column))];
		}
		return $entries;
	}

	/**
	 * @param array<int, array{isNull: bool, value: mixed}> $values
	 * @return list<array{columnId: int, value: mixed}>
	 */
	private static function cells(array $values): array {
		return array_map(static fn (int $id, array $entry): array => ['columnId' => $id, 'value' => $entry['value']], array_keys($values), $values);
	}

	/**
	 * @return list<array{id: int, title: string}>
	 */
	private static function columnIds(RowColumns $columns): array {
		return array_values(array_map(static fn (Column $column): array => [
			'id' => $column->getId(),
			'title' => $column->getTitle(),
		], $columns->all()));
	}

	/**
	 * The row's id and a value for each column the user may see, and for no other.
	 *
	 * @return array{id: ?int, values: object}
	 */
	private function rowFields(RowColumns $columns, Row2 $row): array {
		$stored = array_column($row->getData() ?? [], 'value', 'columnId');
		$values = [];
		foreach ($columns->all() as $id => $column) {
			$values[$columns->key($column)] = $this->cells->read($column, $stored[$id] ?? null);
		}
		// An object, so that titles such as "0" and "1" do not make it a JSON list.
		return ['id' => $row->getId(), 'values' => (object)$values];
	}

	/**
	 * @return array<string, ?string>
	 */
	private static function metaFields(RowColumns $columns, Row2 $row, \DateTimeZone $zone): array {
		$date = static fn (?string $value): ?string => $value === null ? null
			: (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone($zone)->format('c');
		return ($columns->showsMeta(Column::TYPE_META_CREATED_BY) ? ['createdBy' => $row->getCreatedBy()] : [])
			+ ($columns->showsMeta(Column::TYPE_META_CREATED_AT) ? ['createdAt' => $date($row->getCreatedAt())] : [])
			+ ($columns->showsMeta(Column::TYPE_META_UPDATED_BY) ? ['lastEditBy' => $row->getLastEditBy()] : [])
			+ ($columns->showsMeta(Column::TYPE_META_UPDATED_AT) ? ['lastEditAt' => $date($row->getLastEditAt())] : []);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function int(array $arguments, string $key, int $min, int $max = PHP_INT_MAX): int {
		$value = $arguments[$key] ?? null;
		if (!is_int($value) || $value < $min || $value > $max) {
			throw new InvalidToolArgumentException($value === null ? 'Missing required argument: ' . $key : $key . ' must be an integer from ' . $min . ($max === PHP_INT_MAX ? '' : ' to ' . $max));
		}
		return $value;
	}
}
