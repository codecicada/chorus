<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Tables;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Tables\CellValues;
use OCA\Chorus\Providers\Tables\TablesToolProvider;
use OCA\Tables\Db\Column;
use OCA\Tables\Db\Row2;
use OCA\Tables\Db\Table;
use OCA\Tables\Db\View;
use OCA\Tables\Errors\BadRequestError;
use OCA\Tables\Errors\InternalError;
use OCA\Tables\Errors\NotFoundError;
use OCA\Tables\Errors\PermissionError;
use OCA\Tables\Service\ColumnService;
use OCA\Tables\Service\PermissionsService;
use OCA\Tables\Service\RowService;
use OCA\Tables\Service\TableService;
use OCA\Tables\Service\ValueObject\ViewColumnInformation;
use OCA\Tables\Service\ViewService;
use OCP\IDateTimeZone;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TablesToolProviderTest extends TestCase {
	private TableService&MockObject $tables;
	private ViewService&MockObject $views;
	private ColumnService&MockObject $columns;
	private RowService&MockObject $rows;
	private PermissionsService&MockObject $permissions;
	private TablesToolProvider $provider;
	private ToolContext $context;

	protected function setUp(): void {
		$this->tables = $this->createMock(TableService::class);
		$this->views = $this->createMock(ViewService::class);
		$this->columns = $this->createMock(ColumnService::class);
		$this->rows = $this->createMock(RowService::class);
		$this->permissions = $this->createMock(PermissionsService::class);
		$users = $this->createStub(IUserManager::class);
		// Nextcloud finds a user by id in any letter case.
		$bob = $this->createConfiguredStub(IUser::class, ['getUID' => 'bob']);
		$users->method('get')->willReturnCallback(static fn (string $id): ?IUser => strtolower($id) === 'bob' ? $bob : null);
		$groups = $this->createStub(IGroupManager::class);
		$staff = $this->createConfiguredStub(IGroup::class, ['getGID' => 'staff']);
		$groups->method('get')->willReturnCallback(static fn (string $id): ?IGroup => $id === 'staff' ? $staff : null);
		$zone = $this->createStub(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Paris'));
		$this->provider = new TablesToolProvider($this->tables, $this->views, $this->columns, $this->rows, $this->permissions, new CellValues($users, $groups), $zone);
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
	}

	/**
	 * @param array<string, mixed> $getters
	 */
	private function column(int $id, string $title, string $type = 'text', string $subtype = 'line', array $getters = []): Column {
		return $this->createConfiguredStub(Column::class, $getters + ['getId' => $id, 'getTitle' => $title, 'getType' => $type, 'getSubtype' => $subtype]);
	}

	/**
	 * @param array<int, mixed> $cells
	 */
	private function row(int $id, array $cells, int $tableId = 5): Row2 {
		$data = [];
		foreach ($cells as $columnId => $value) {
			$data[] = ['columnId' => $columnId, 'value' => $value];
		}
		return $this->createConfiguredStub(Row2::class, [
			'getId' => $id, 'getTableId' => $tableId, 'getData' => $data,
			'getCreatedBy' => 'bob', 'getCreatedAt' => '2026-07-01 10:00:00', 'getLastEditBy' => 'alice', 'getLastEditAt' => '2026-07-02 10:00:00',
		]);
	}

	/**
	 * Table 5 with these columns and rights for alice.
	 *
	 * @param list<Column> $columns
	 * @param list<string> $rights
	 */
	private function table(array $columns = [], array $rights = ['read', 'create', 'update', 'delete']): Table {
		$table = $this->createConfiguredStub(Table::class, ['getId' => 5, 'getTitle' => 'Projects', 'getOwnership' => 'alice']);
		$this->permissions->method('canReadColumnsByTableId')->willReturnCallback(static fn (int $id, ?string $user): bool => $id === 5 && $user === 'alice');
		$this->permissions->method('canReadRowsByElementId')->willReturnCallback(static fn (int $id, string $type, ?string $user): bool => $id === 5 && $type === 'table' && $user === 'alice' && in_array('read', $rights, true));
		$this->permissions->method('canCreateRows')->willReturnCallback(static fn ($element, string $type, ?string $user): bool => $type === 'table' && $user === 'alice' && in_array('create', $rights, true));
		$this->permissions->method('canUpdateRowsByTableId')->willReturnCallback(static fn (int $id, ?string $user): bool => $user === 'alice' && in_array('update', $rights, true));
		$this->permissions->method('canDeleteRowsByTableId')->willReturnCallback(static fn (?int $id, ?string $user): bool => $user === 'alice' && in_array('delete', $rights, true));
		$this->tables->method('find')->with(5, true, 'alice')->willReturn($table);
		$this->columns->method('findAllByTable')->with(5, 'alice')->willReturn($columns);
		return $table;
	}

	/**
	 * View 9 of table 5, the only thing shared with alice.
	 *
	 * @param list<Column> $columns
	 * @param list<int> $columnIds the ids the view holds, in display order; may include negative ones
	 * @param list<string> $rights
	 * @param array<int, ViewColumnInformation> $settings
	 */
	private function view(array $columns, array $columnIds, array $rights = ['read', 'create', 'update', 'delete'], array $settings = []): View {
		$view = $this->createStub(View::class);
		$view->method('getId')->willReturn(9);
		$view->method('getTitle')->willReturn('Open');
		$view->method('getTableId')->willReturn(5);
		$view->method('getColumnIds')->willReturn($columnIds);
		$view->method('getColumnsArray')->willReturn($columnIds);
		$view->method('findColumnSettingsForColumn')->willReturnCallback(static fn (int $id): ?ViewColumnInformation => $settings[$id] ?? null);
		$this->permissions->method('canReadColumnsByViewId')->willReturnCallback(static fn (int $id, ?string $user): bool => $id === 9 && $user === 'alice');
		$this->permissions->method('canReadRowsByElementId')->willReturnCallback(static fn (int $id, string $type, ?string $user): bool => $id === 9 && $type === 'view' && $user === 'alice' && in_array('read', $rights, true));
		$this->permissions->method('canCreateRows')->willReturnCallback(static fn ($element, string $type, ?string $user): bool => $type === 'view' && $user === 'alice' && in_array('create', $rights, true));
		$this->permissions->method('canUpdateRowsByViewId')->willReturnCallback(static fn (int $id, ?string $user): bool => $user === 'alice' && in_array('update', $rights, true));
		$this->permissions->method('canDeleteRowsByViewId')->willReturnCallback(static fn (int $id, ?string $user): bool => $user === 'alice' && in_array('delete', $rights, true));
		$this->views->method('find')->with(9, true, 'alice')->willReturn($view);
		$this->columns->method('findAllByView')->with(9, 'alice')->willReturn($columns);
		return $view;
	}

	private function call(string $tool, array $arguments = []): ToolResult {
		return $this->provider->callTool($tool, $arguments, $this->context);
	}

	/** @return array<string, mixed> */
	private function data(string $tool, array $arguments = []): array {
		$result = $this->call($tool, $arguments);
		$this->assertFalse($result->isError());
		return json_decode($result->toArray()['content'][0]['text'], true);
	}

	private function assertRefused(string $message, string $tool, array $arguments = []): void {
		try {
			$this->call($tool, $arguments);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
			return;
		}
		$this->fail($tool . ' was not refused');
	}

	public function testToolsAndHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent, $tool->openWorld];
		}
		$this->assertSame([
			'list_tables' => [true, false, false, false],
			'list_columns' => [true, false, false, false],
			'list_rows' => [true, false, false, false],
			'create_row' => [false, false, false, false],
			'update_row' => [false, true, true, false],
			'delete_row' => [false, true, false, false],
		], $hints);
	}

	public function testListTablesListsTablesAndViewsWithoutTheTutorial(): void {
		$own = $this->createConfiguredStub(Table::class, ['getId' => 5, 'getTitle' => 'Projects', 'getOwnership' => 'alice']);
		$remote = $this->createConfiguredStub(Table::class, ['getId' => 6, 'isFederated' => true]);
		$ownView = $this->createConfiguredStub(View::class, ['getId' => 9, 'getTitle' => 'Open', 'getTableId' => 5, 'getOwnership' => 'alice']);
		$sharedView = $this->createConfiguredStub(View::class, ['getId' => 10, 'getTitle' => 'Theirs', 'getTableId' => 77, 'getOwnership' => 'bob']);
		$remoteView = $this->createConfiguredStub(View::class, ['getId' => 11, 'isFederated' => true]);
		$this->tables->expects($this->once())->method('findAll')->with('alice', true, false, false)->willReturn([$own, $remote]);
		$this->permissions->method('canManageTable')->willReturn(true);
		$this->views->expects($this->once())->method('findAll')->with($own, 'alice')->willReturn([$ownView]);
		$this->views->method('findSharedViewsWithMe')->with('alice')->willReturn([$ownView, $sharedView, $remoteView]);
		$this->permissions->method('canReadRowsByElementId')->willReturn(true);
		$this->permissions->method('canCreateRows')->willReturnCallback(static fn ($element): bool => $element === $own);

		$items = $this->data('list_tables')['items'];

		$this->assertSame([['table', 5], ['view', 9], ['view', 10]], array_map(static fn (array $item): array => [$item['type'], $item['id']], $items));
		$this->assertSame([true, true, false, false], [$items[0]['canRead'], $items[0]['canCreate'], $items[0]['canUpdate'], $items[0]['canDelete']]);
		$this->assertFalse($items[1]['canCreate']);
		$this->assertSame(5, $items[1]['tableId']);
		$this->assertNull($items[2]['tableId'], 'the user cannot see the table of this view');
	}

	public function testListTablesAsksForViewsOnlyOfManagedTables(): void {
		$this->tables->method('findAll')->willReturn([$this->createConfiguredStub(Table::class, ['getId' => 5])]);
		$this->permissions->method('canManageTable')->willReturn(false);
		$this->views->expects($this->never())->method('findAll');
		$this->assertCount(1, $this->data('list_tables')['items']);
	}

	public function testListTablesLeavesOutAViewTheUserCannotRead(): void {
		// Tables does not open a view for someone who may only add rows to it.
		$this->views->method('findSharedViewsWithMe')->willReturn([$this->createConfiguredStub(View::class, ['getId' => 9])]);
		$this->permissions->method('canCreateRows')->willReturn(true);
		$this->assertSame([], $this->data('list_tables')['items']);
	}

	public function testSourceIsATableOrAView(): void {
		$this->assertRefused('Pass either tableId or viewId', 'list_rows');
		$this->assertRefused('Pass either tableId or viewId', 'list_rows', ['tableId' => 5, 'viewId' => 9]);
	}

	/** @return array<string, array{string}> */
	public static function sourceTools(): array {
		return ['list_columns' => ['list_columns'], 'list_rows' => ['list_rows'], 'create_row' => ['create_row'], 'update_row' => ['update_row'], 'delete_row' => ['delete_row']];
	}

	#[DataProvider('sourceTools')]
	public function testUnseenSourceIsNotFoundAndNothingIsRead(string $tool): void {
		$this->table();
		foreach (['findAllByTable', 'findAllByView', 'find', 'create', 'updateSet', 'delete', 'isRowInViewPresent'] as $method) {
			$this->rows->expects($this->never())->method($method);
		}
		$this->assertRefused('Not found: table 6', $tool, ['tableId' => 6, 'rowId' => 1, 'values' => ['Name' => 'x']]);
		$this->assertRefused('Not found: view 6', $tool, ['viewId' => 6, 'rowId' => 1, 'values' => ['Name' => 'x']]);
	}

	public function testSourceDeletedMeanwhileIsNotFound(): void {
		$this->permissions->method('canReadColumnsByTableId')->willReturn(true);
		$this->tables->method('find')->willThrowException(new NotFoundError('gone'));
		$this->assertRefused('Not found: table 5', 'list_columns', ['tableId' => 5]);
	}

	public function testFederatedSourceIsNotSupported(): void {
		$this->permissions->method('canReadColumnsByViewId')->willReturn(true);
		$this->views->method('find')->willReturn($this->createConfiguredStub(View::class, ['getId' => 9, 'isFederated' => true]));
		$this->assertRefused('Not supported: view 9 is shared from another server', 'list_rows', ['viewId' => 9]);
	}

	public function testListColumns(): void {
		$this->table([
			$this->column(1, 'Name', getters: ['getMandatory' => true, 'getTextMaxLength' => 80]),
			$this->column(2, 'State', 'selection', '', ['getSelectionOptionsArray' => [['id' => 0, 'label' => 'Open', 'uuid' => 'u']], 'getSelectionDefault' => '0']),
			$this->column(3, 'Parent', 'relation', ''),
			$this->column(4, 'State', 'number', 'progress'),
		]);
		$items = $this->data('list_columns', ['tableId' => 5])['items'];
		$this->assertSame(['Name', '#2', 'Parent', '#4'], array_column($items, 'key'));
		$this->assertSame(['text/line', 'selection', 'relation', 'number/progress'], array_column($items, 'type'));
		$this->assertSame([true, true, false, true], array_column($items, 'writable'));
		$this->assertSame([true, 80], [$items[0]['mandatory'], $items[0]['maxLength']]);
		$this->assertSame([['id' => 0, 'label' => 'Open']], $items[1]['options']);
		$this->assertSame(0, $items[1]['default']);
	}

	public function testListColumnsOfAViewInItsOrder(): void {
		$this->view(
			[$this->column(1, 'Name'), $this->column(2, 'State')], [2, 1],
			settings: [2 => $this->createConfiguredStub(ViewColumnInformation::class, ['isReadonly' => true, 'isMandatory' => true])],
		);
		$items = $this->data('list_columns', ['viewId' => 9])['items'];
		$this->assertSame([2, 1], array_column($items, 'id'));
		$this->assertSame([false, true], array_column($items, 'writable'));
		$this->assertSame([true, false], array_column($items, 'mandatory'));
	}

	public function testListRowsReadsEveryType(): void {
		$options = ['getSelectionOptionsArray' => [['id' => 0, 'label' => 'Open'], ['id' => 1, 'label' => 'Done']]];
		$this->table([
			$this->column(1, 'Name'),
			$this->column(2, 'Link', 'text', 'link'),
			$this->column(3, 'Cost', 'number', '', ['getNumberDecimals' => 2]),
			$this->column(4, 'When', 'datetime', ''),
			$this->column(5, 'State', 'selection', '', $options),
			$this->column(6, 'Tags', 'selection', 'multi', $options),
			$this->column(7, 'Paid', 'selection', 'check'),
			$this->column(8, 'Who', 'usergroup', ''),
			$this->column(9, 'Parent', 'relation', ''),
			$this->column(10, 'Empty'),
		]);
		$this->rows->expects($this->once())->method('findAllByTable')->with(5, 'alice', 51, 0)->willReturn([$this->row(3, [
			1 => 'Site', 2 => '{"title":"Home","value":"https://example.org","providerId":"url"}', 3 => 1.5, 4 => '2026-07-01 09:30',
			5 => 1, 6 => [0, 7], 7 => 'true', 8 => [['id' => 'bob', 'type' => 0, 'displayName' => 'Bob'], ['id' => 'staff', 'type' => 1, 'displayName' => 'Staff']], 9 => 44,
		])]);

		$data = $this->data('list_rows', ['tableId' => 5]);

		$this->assertSame(['id' => 1, 'title' => 'Name'], $data['columns'][0]);
		$this->assertNull($data['nextOffset']);
		$this->assertSame([
			'id' => 3,
			'values' => [
				'Name' => 'Site',
				'Link' => ['title' => 'Home', 'url' => 'https://example.org'],
				'Cost' => 1.5,
				'When' => '2026-07-01 09:30',
				'State' => ['id' => 1, 'label' => 'Done'],
				'Tags' => [['id' => 0, 'label' => 'Open'], ['id' => 7, 'label' => null]],
				'Paid' => true,
				'Who' => [['type' => 'user', 'id' => 'bob', 'displayName' => 'Bob'], ['type' => 'group', 'id' => 'staff', 'displayName' => 'Staff']],
				'Parent' => 44,
				'Empty' => null,
			],
			'createdBy' => 'bob',
			'createdAt' => '2026-07-01T12:00:00+02:00',
			'lastEditBy' => 'alice',
			'lastEditAt' => '2026-07-02T12:00:00+02:00',
		], $data['items'][0]);
	}

	public function testRepeatedTitlesAreKeyedByColumnId(): void {
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Note'), $this->column(3, 'Note'), $this->column(4, '#1'), $this->column(5, '2026')]);
		$this->rows->method('findAllByTable')->willReturn([$this->row(3, [1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd', 5 => 'e'])]);
		$this->assertSame(['Name' => 'a', '#2' => 'b', '#3' => 'c', '#4' => 'd', 2026 => 'e'], $this->data('list_rows', ['tableId' => 5])['items'][0]['values']);
	}

	public function testRowValuesAreAlwaysAnObject(): void {
		$this->table([$this->column(1, '0')]);
		$this->rows->method('findAllByTable')->willReturn([$this->row(3, [1 => 'a'])]);
		$this->assertStringContainsString('"values":{"0":"a"}', $this->call('list_rows', ['tableId' => 5])->toArray()['content'][0]['text']);
	}

	public function testListRowsPages(): void {
		$this->table([$this->column(1, 'Name')]);
		$this->rows->expects($this->once())->method('findAllByTable')->with(5, 'alice', 3, 4)->willReturn([$this->row(1, []), $this->row(2, []), $this->row(3, [])]);
		$data = $this->data('list_rows', ['tableId' => 5, 'limit' => 2, 'offset' => 4]);
		$this->assertSame([1, 2], array_column($data['items'], 'id'));
		$this->assertSame(6, $data['nextOffset']);
	}

	public function testListRowsEndsAPageEarlyWhenItIsLarge(): void {
		$this->table([$this->column(1, 'Name')]);
		$large = str_repeat('x', 700 * 1024);
		$this->rows->method('findAllByTable')->willReturn([$this->row(1, [1 => $large]), $this->row(2, [1 => $large])]);
		$data = $this->data('list_rows', ['tableId' => 5]);
		$this->assertSame([1], array_column($data['items'], 'id'));
		$this->assertSame(1, $data['nextOffset']);
	}

	public function testListRowsLimits(): void {
		$this->table();
		$this->assertRefused('limit must be an integer from 1 to 200', 'list_rows', ['tableId' => 5, 'limit' => 201]);
		$this->assertRefused('offset must be an integer from 0', 'list_rows', ['tableId' => 5, 'offset' => -1]);
	}

	public function testListRowsNeedsTheReadRight(): void {
		$this->table([], ['create']);
		$this->rows->expects($this->never())->method('findAllByTable');
		$this->assertRefused('Not permitted: read rows in table 5', 'list_rows', ['tableId' => 5]);
	}

	public function testBrokenTablesIsNotReportedAsARefusal(): void {
		$this->table();
		$this->rows->method('findAllByTable')->willThrowException(new InternalError('database'));
		$this->expectException(InternalError::class);
		$this->call('list_rows', ['tableId' => 5]);
	}

	public function testViewRowsHoldOnlyTheViewsColumns(): void {
		$this->view([$this->column(1, 'Name')], [1, Column::TYPE_META_CREATED_AT]);
		$this->rows->expects($this->never())->method('findAllByTable');
		$this->rows->expects($this->once())->method('findAllByView')->with(9, 'alice', 51, 0)->willReturn([$this->row(3, [1 => 'a', 2 => 'hidden'])]);
		$result = $this->call('list_rows', ['viewId' => 9]);
		$this->assertStringNotContainsString('hidden', $result->toArray()['content'][0]['text']);
		$this->assertSame(
			[['id' => 3, 'values' => ['Name' => 'a'], 'createdAt' => '2026-07-01T12:00:00+02:00']],
			json_decode($result->toArray()['content'][0]['text'], true)['items'],
		);
	}

	/** @return array<string, array{array<string, mixed>, mixed, mixed}> */
	public static function goodValues(): array {
		$options = ['getSelectionOptionsArray' => [['id' => 0, 'label' => 'Open'], ['id' => 1, 'label' => 'Done']]];
		$people = ['getUsergroupSelectUsers' => true, 'getUsergroupSelectGroups' => true, 'getUsergroupSelectTeams' => true, 'getUsergroupMultipleItems' => true];
		return [
			'text' => [['text', 'line', ['getTextMaxLength' => 2]], 'éà', 'éà'],
			'link' => [['text', 'link'], 'https://example.org/a', '{"title":"https:\/\/example.org\/a","resourceUrl":"https:\/\/example.org\/a"}'],
			'link as read' => [['text', 'link', ['getTextAllowedPattern' => 'url,files']], ['title' => 'A', 'url' => 'http://localhost/a'], '{"title":"A","resourceUrl":"http:\/\/localhost\/a"}'],
			'number' => [['number', '', ['getNumberDecimals' => 1, 'getNumberMin' => 1.0, 'getNumberMax' => 2.0]], 1.5, 1.5],
			'zero' => [['number', ''], 0, 0],
			'progress' => [['number', 'progress'], 100, 100],
			'stars' => [['number', 'stars'], 5, 5],
			'date and time' => [['datetime', ''], '2026-02-28 23:59', '2026-02-28 23:59'],
			'date' => [['datetime', 'date'], '2028-02-29', '2028-02-29'],
			'time' => [['datetime', 'time'], '07:05', '07:05'],
			'option by id' => [['selection', '', $options], 0, 0],
			'option by label' => [['selection', '', $options], 'Done', 1],
			'option as read' => [['selection', '', $options], ['id' => 1, 'label' => 'Done'], 1],
			'options' => [['selection', 'multi', $options], ['Done', 0, 1], [0, 1]],
			'options emptied' => [['selection', 'multi', $options], [], []],
			'check' => [['selection', 'check'], true, true],
			'people' => [['usergroup', '', $people], [['type' => 'user', 'id' => 'bob'], ['type' => 'group', 'id' => 'staff'], ['type' => 'team', 'id' => 'c1']], [['id' => 'bob', 'type' => 0], ['id' => 'staff', 'type' => 1], ['id' => 'c1', 'type' => 2]]],
			'user in another letter case' => [['usergroup', '', $people], [['type' => 'user', 'id' => 'Bob'], ['type' => 'user', 'id' => 'bob']], [['id' => 'bob', 'type' => 0]]],
		];
	}

	#[DataProvider('goodValues')]
	public function testCreateRowPassesValuesInTablesForm(array $column, mixed $value, mixed $sent): void {
		$this->table([$this->column(1, 'Field', $column[0], $column[1], $column[2] ?? [])]);
		$this->rows->expects($this->once())->method('create')->with(5, null, $this->identicalTo([['columnId' => 1, 'value' => $sent]]), 'alice')->willReturn($this->row(3, [1 => null]));
		$this->assertSame(3, $this->data('create_row', ['tableId' => 5, 'values' => ['Field' => $value]])['id']);
	}

	public function testCreateRowLeavesOutNulls(): void {
		// Tables stores an emptied text as '', which its uniqueness check would refuse a second time.
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Code', getters: ['getTextUnique' => true])]);
		$this->rows->expects($this->once())->method('create')->with(5, null, [['columnId' => 1, 'value' => 'a']], 'alice')->willReturn($this->row(3, [1 => 'a']));
		$this->data('create_row', ['tableId' => 5, 'values' => ['Name' => 'a', 'Code' => null]]);
	}

	/** @return array<string, array{string, string, mixed}> */
	public static function emptyValues(): array {
		return [
			'text' => ['text', 'line', ''], 'link' => ['text', 'link', null], 'number' => ['number', '', null], 'stars' => ['number', 'stars', 0],
			'date' => ['datetime', 'date', null], 'option' => ['selection', '', null], 'options' => ['selection', 'multi', []],
			'check' => ['selection', 'check', false], 'people' => ['usergroup', '', []],
		];
	}

	#[DataProvider('emptyValues')]
	public function testUpdateRowEmptiesAValue(string $type, string $subtype, mixed $sent): void {
		$this->table([$this->column(1, 'Field', $type, $subtype)]);
		$this->rows->method('find')->willReturn($this->row(3, []));
		$this->rows->expects($this->once())->method('updateSet')->with(3, null, $this->identicalTo([['columnId' => 1, 'value' => $sent]]), 'alice', 5)->willReturn($this->row(3, [1 => $sent]));
		$this->data('update_row', ['tableId' => 5, 'rowId' => 3, 'values' => ['Field' => null]]);
	}

	/** @return array<string, array{array<string, mixed>, mixed, string}> */
	public static function badValues(): array {
		$options = ['getSelectionOptionsArray' => [['id' => 0, 'label' => 'Open'], ['id' => 1, 'label' => 'Same'], ['id' => 2, 'label' => 'Same']]];
		$users = ['getUsergroupSelectUsers' => true];
		return [
			'text' => [['text', 'line'], 5, 'must be a string'],
			'long text' => [['text', 'line', ['getTextMaxLength' => 2]], 'abc', 'must be at most 2 characters'],
			'mandatory' => [['text', 'line', ['getMandatory' => true]], '', 'is mandatory and cannot be empty'],
			'link' => [['text', 'link'], 'javascript:alert(1)', 'must be an http or https URL, or {"title", "url"} with one'],
			'link title' => [['text', 'link'], ['title' => 'a (http://b)', 'url' => 'https://example.org'], 'cannot have a link title that contains " (http"'],
			'link provider' => [['text', 'link', ['getTextAllowedPattern' => 'files']], 'https://example.org', 'does not accept plain URLs, only links from: files'],
			'number' => [['number', ''], '5', 'must be a number'],
			'decimals' => [['number', '', ['getNumberDecimals' => 1]], 1.25, 'must have at most 1 decimals'],
			'whole number' => [['number', ''], 1.5, 'must be a whole number'],
			'minimum' => [['number', '', ['getNumberMin' => 2.0]], 1, 'must be at least 2'],
			'maximum' => [['number', '', ['getNumberMax' => 2.0]], 3, 'must be at most 2'],
			'progress' => [['number', 'progress'], 101, 'must be a whole number from 0 to 100'],
			'stars' => [['number', 'stars'], 6, 'must be a whole number from 0 to 5'],
			'date and time' => [['datetime', ''], '2026-02-28', 'must be a valid YYYY-MM-DD HH:MM'],
			'date' => [['datetime', 'date'], '2026-02-30', 'must be a valid YYYY-MM-DD'],
			'time' => [['datetime', 'time'], '25:00', 'must be a valid HH:MM'],
			'option' => [['selection', '', $options], 'Closed', 'has no such option; its options are in tables_list_columns'],
			'ambiguous option' => [['selection', '', $options], 'Same', 'has several options "Same": use one of the ids 1, 2'],
			'options' => [['selection', 'multi', $options], 'Open', 'must be a list of option ids or labels'],
			'check' => [['selection', 'check'], 'yes', 'must be true or false'],
			'people' => [['usergroup', '', $users], 'bob', 'must be a list of {"type": "user", "group" or "team", "id"}'],
			'unknown user' => [['usergroup', '', $users], [['type' => 'user', 'id' => 'zoe']], 'names an unknown user: zoe'],
			'groups not accepted' => [['usergroup', '', $users], [['type' => 'group', 'id' => 'staff']], 'does not accept the type group'],
			'one person only' => [['usergroup', '', $users + ['getUsergroupSelectGroups' => true]], [['type' => 'user', 'id' => 'bob'], ['type' => 'group', 'id' => 'staff']], 'accepts one entry only'],
			'unsupported type' => [['relation', ''], 4, 'has the type relation, which Chorus can read but not write'],
		];
	}

	#[DataProvider('badValues')]
	public function testBadValueNamesItsColumn(array $column, mixed $value, string $problem): void {
		$this->table([$this->column(1, 'Field', $column[0], $column[1], $column[2] ?? [])]);
		$this->rows->expects($this->never())->method('create');
		$this->assertRefused('Column "Field" (#1) ' . $problem, 'create_row', ['tableId' => 5, 'values' => ['Field' => $value]]);
	}

	public function testColumnsInAWrite(): void {
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Note'), $this->column(3, 'Note')]);
		$this->rows->expects($this->once())->method('create')
			->with(5, null, [['columnId' => 1, 'value' => 'a'], ['columnId' => 3, 'value' => 'c']], 'alice')->willReturn($this->row(3, [1 => 'a', 3 => 'c']));
		$this->assertRefused('Column title "Note" is ambiguous: use one of #2, #3', 'create_row', ['tableId' => 5, 'values' => ['Note' => 'x']]);
		$this->assertRefused('Not found: column "note"', 'create_row', ['tableId' => 5, 'values' => ['note' => 'x']]);
		$this->assertRefused('Not found: column #8', 'create_row', ['tableId' => 5, 'values' => ['#8' => 'x']]);
		$this->assertRefused('Column "Name" (#1) is named twice', 'create_row', ['tableId' => 5, 'values' => ['Name' => 'x', '#1' => 'y']]);
		$this->assertRefused('values must name at least one column', 'create_row', ['tableId' => 5, 'values' => []]);
		$this->assertRefused('Missing required argument: values', 'create_row', ['tableId' => 5]);
		$this->assertSame(['Name' => 'a', '#2' => null, '#3' => 'c'], $this->data('create_row', ['tableId' => 5, 'values' => ['Name' => 'a', '#3' => 'c']])['values']);
	}

	public function testCreateRowNeedsMandatoryColumns(): void {
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Owner', getters: ['getMandatory' => true])]);
		$this->rows->expects($this->never())->method('create');
		$this->assertRefused('Column "Owner" (#2) is mandatory and has no value', 'create_row', ['tableId' => 5, 'values' => ['Name' => 'a']]);
	}

	public function testWritesNeedTheirRight(): void {
		$this->table([$this->column(1, 'Name')], ['read']);
		foreach (['create', 'updateSet', 'delete'] as $method) {
			$this->rows->expects($this->never())->method($method);
		}
		$arguments = ['tableId' => 5, 'rowId' => 3, 'values' => ['Name' => 'a']];
		$this->assertRefused('Not permitted: create rows in table 5', 'create_row', $arguments);
		$this->assertRefused('Not permitted: update rows in table 5', 'update_row', $arguments);
		$this->assertRefused('Not permitted: delete rows in table 5', 'delete_row', $arguments);
	}

	public function testCreateRowInAView(): void {
		$this->view([$this->column(1, 'Name'), $this->column(2, 'State')], [1, 2], settings: [2 => $this->createConfiguredStub(ViewColumnInformation::class, ['isReadonly' => true])]);
		$this->rows->expects($this->once())->method('create')->with(null, 9, [['columnId' => 1, 'value' => 'a']], 'alice')->willReturn($this->row(3, [1 => 'a', 7 => 'hidden']));
		$this->assertRefused('Column "State" (#2) is read-only in this view', 'create_row', ['viewId' => 9, 'values' => ['State' => 'x']]);
		$this->assertRefused('Not found: column #7', 'create_row', ['viewId' => 9, 'values' => ['#7' => 'x']]);
		$this->assertSame(['Name' => 'a', 'State' => null], $this->data('create_row', ['viewId' => 9, 'values' => ['Name' => 'a']])['values']);
	}

	public function testTablesOwnRefusalIsPassedOn(): void {
		$this->table([$this->column(1, 'Name')]);
		$this->rows->method('create')->willThrowException(new BadRequestError('Column "Name" contains a non-unique value.'));
		$this->assertRefused('Tables refused the values: Column "Name" contains a non-unique value.', 'create_row', ['tableId' => 5, 'values' => ['Name' => 'a']]);
	}

	public function testUpdateRow(): void {
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Note')]);
		$this->rows->method('find')->with(3)->willReturn($this->row(3, []));
		$this->rows->expects($this->once())->method('updateSet')->with(3, null, [['columnId' => 1, 'value' => 'b']], 'alice', 5)->willReturn($this->row(3, [1 => 'b', 2 => 'kept']));
		$this->assertSame(['Name' => 'b', 'Note' => 'kept'], $this->data('update_row', ['tableId' => 5, 'rowId' => 3, 'values' => ['Name' => 'b']])['values']);
	}

	public function testUpdateRowReportsAValueTablesKept(): void {
		$this->table([$this->column(1, 'Name'), $this->column(2, 'Note')]);
		$this->rows->method('find')->willReturn($this->row(3, []));
		$this->rows->method('updateSet')->willReturn($this->row(3, [1 => '1.0', 2 => 'n']));
		$result = $this->call('update_row', ['tableId' => 5, 'rowId' => 3, 'values' => ['Name' => '1', 'Note' => 'n']]);
		$this->assertTrue($result->isError());
		$this->assertStringContainsString('Row 3 keeps the old value of Column "Name" (#1): ', $result->toArray()['content'][0]['text']);
	}

	public function testUpdateRowComparesPeopleWithoutTheirDisplayNames(): void {
		$this->table([$this->column(1, 'Who', 'usergroup', '', ['getUsergroupSelectUsers' => true])]);
		$this->rows->method('find')->willReturn($this->row(3, []));
		$this->rows->method('updateSet')->willReturn($this->row(3, [1 => [['id' => 'bob', 'type' => 0, 'displayName' => 'Bob']]]));
		$this->assertSame(3, $this->data('update_row', ['tableId' => 5, 'rowId' => 3, 'values' => ['Who' => [['type' => 'user', 'id' => 'bob']]]])['id']);
	}

	public function testARowOfAnotherTableIsNotFound(): void {
		$this->table([$this->column(1, 'Name')]);
		$this->rows->method('find')->willReturnCallback(fn (int $id): Row2 => match ($id) {
			3 => $this->row(3, [], 8),
			4 => throw new PermissionError('no'),
			default => throw new NotFoundError('no'),
		});
		$this->rows->expects($this->never())->method('updateSet');
		$this->rows->expects($this->never())->method('delete');
		foreach ([3, 4, 99] as $id) {
			$this->assertRefused('Not found: row ' . $id . ' in table 5', 'update_row', ['tableId' => 5, 'rowId' => $id, 'values' => ['Name' => 'a']]);
			$this->assertRefused('Not found: row ' . $id . ' in table 5', 'delete_row', ['tableId' => 5, 'rowId' => $id]);
		}
	}

	public function testARowOutsideTheViewIsNotFound(): void {
		$this->view([$this->column(1, 'Name')], [1]);
		$this->rows->method('isRowInViewPresent')->willReturnCallback(static fn (int $row, int $view, string $user): bool => $row === 3 && $view === 9 && $user === 'alice');
		$this->rows->expects($this->once())->method('updateSet')->with(3, 9, [['columnId' => 1, 'value' => 'a']], 'alice', null)->willReturn($this->row(3, [1 => 'a']));
		$this->rows->expects($this->once())->method('delete')->with(3, 9, 'alice', null)->willReturn($this->row(3, []));
		$this->assertRefused('Not found: row 4 in view 9', 'update_row', ['viewId' => 9, 'rowId' => 4, 'values' => ['Name' => 'a']]);
		$this->assertRefused('Not found: row 4 in view 9', 'delete_row', ['viewId' => 9, 'rowId' => 4]);
		$this->assertRefused('Not found: table 5', 'delete_row', ['tableId' => 5, 'rowId' => 3]);
		$this->data('update_row', ['viewId' => 9, 'rowId' => 3, 'values' => ['Name' => 'a']]);
		$this->assertSame(['deleted' => 3], $this->data('delete_row', ['viewId' => 9, 'rowId' => 3]));
	}

	public function testDeleteRowOfATable(): void {
		$this->table();
		$this->rows->method('find')->willReturn($this->row(3, []));
		$this->rows->expects($this->once())->method('delete')->with(3, null, 'alice', 5)->willReturn($this->row(3, []));
		$this->assertSame(['deleted' => 3], $this->data('delete_row', ['tableId' => 5, 'rowId' => 3]));
	}

	public function testUnknownTool(): void {
		$this->assertRefused('Unknown tool: create_table', 'create_table');
	}
}
