<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Calendar\CalDavGateway;
use OCA\Chorus\Providers\Calendar\CalendarToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\IDateTimeZone;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

class CalendarToolProviderTest extends TestCase {
	private IManager&MockObject $manager;
	private CalDavGateway&MockObject $gateway;
	private ICalendarQuery&MockObject $query;
	private CalendarToolProvider $provider;
	private ToolContext $context;
	/** @var array<string, ICreateFromString&ICalendarIsWritable&ICalendarIsShared&MockObject> */
	private array $calendars = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(IManager::class);
		$this->gateway = $this->createMock(CalDavGateway::class);
		$this->query = $this->createMock(ICalendarQuery::class);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('America/New_York'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new CalendarToolProvider($this->manager, $this->gateway, $zone);

		$this->addCalendar('personal', writable: true, shared: false);
		$this->addCalendar('team', writable: false, shared: true);
		$this->addCalendar('old', writable: true, shared: false, deleted: true);
		$this->manager->method('getCalendarsForPrincipal')->willReturnCallback(function (string $principal, array $uris): array {
			$this->assertSame('principals/users/alice', $principal);
			return array_values(array_filter($this->calendars, static fn ($c): bool => $uris === [] || in_array($c->getUri(), $uris, true)));
		});
		$this->manager->method('newQuery')->with('principals/users/alice')->willReturn($this->query);
	}

	private function addCalendar(string $uri, bool $writable, bool $shared, bool $deleted = false): void {
		$calendar = $this->createMockForIntersectionOfInterfaces([ICreateFromString::class, ICalendarIsWritable::class, ICalendarIsShared::class]);
		$calendar->method('getUri')->willReturn($uri);
		$calendar->method('getDisplayName')->willReturn(ucfirst($uri));
		$calendar->method('getDisplayColor')->willReturn('#0082c9');
		$calendar->method('isWritable')->willReturn($writable);
		$calendar->method('isShared')->willReturn($shared);
		$calendar->method('isDeleted')->willReturn($deleted);
		$this->calendars[$uri] = $calendar;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function call(string $tool, array $arguments = []): array {
		$result = $this->provider->callTool($tool, $arguments, $this->context);
		$this->assertInstanceOf(ToolResult::class, $result);
		return $result->toArray();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertRefused(string $message, string $tool, array $arguments): void {
		try {
			$result = $this->call($tool, $arguments);
			$this->assertTrue($result['isError'] ?? false, 'expected a refusal');
			$this->assertSame($message, $result['content'][0]['text']);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	private const EVENT = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:e1\r\nDTSTAMP:20261201T000000Z\r\nSUMMARY:Dentist\r\nLOCATION:Main St\r\nDTSTART:20261203T190000Z\r\nDTEND:20261203T200000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
	private const TASK = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VTODO\r\nUID:t1\r\nDTSTAMP:20261201T000000Z\r\nSUMMARY:Buy milk\r\nSTATUS:NEEDS-ACTION\r\nEND:VTODO\r\nEND:VCALENDAR\r\n";

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testPublishesNineToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive];
		}
		$this->assertSame([
			'list_calendars' => [true, false],
			'list_events' => [true, false],
			'create_event' => [false, false],
			'update_event' => [false, true],
			'delete_event' => [false, true],
			'list_tasks' => [true, false],
			'create_task' => [false, false],
			'update_task' => [false, true],
			'delete_task' => [false, true],
		], $hints);
	}

	public function testAWriteGrantAllowsListingAndCreatingOnly(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_calendars', 'list_events', 'create_event', 'list_tasks', 'create_task'], $allowed);
	}

	public function testListCalendarsSkipsTheTrashBin(): void {
		$this->assertSame(['items' => [
			['id' => 'personal', 'name' => 'Personal', 'color' => '#0082c9', 'writable' => true, 'shared' => false],
			['id' => 'team', 'name' => 'Team', 'color' => '#0082c9', 'writable' => false, 'shared' => true],
		]], $this->call('list_calendars')['structuredContent']);
	}

	public function testUnknownCalendar(): void {
		$this->assertRefused('Not found: calendar nope', 'list_events', ['from' => '2026-12-03', 'to' => '2026-12-04', 'calendar' => 'nope']);
		$this->assertRefused('Not found: calendar old', 'create_event', ['calendar' => 'old', 'summary' => 'x', 'start' => '2026-12-03']);
	}

	public function testListEventsQueriesTheRangeAndSortsByStart(): void {
		$utc = new DateTimeZone('UTC');
		$this->query->expects($this->once())->method('addType')->with('VEVENT');
		$this->query->expects($this->once())->method('addSearchCalendar')->with('personal');
		$this->query->expects($this->once())->method('setSearchPattern')->with('dent');
		$this->query->expects($this->exactly(3))->method('addSearchProperty');
		$this->query->expects($this->once())->method('setTimerangeStart')->with(new DateTimeImmutable('2026-12-03 00:00', new DateTimeZone('America/New_York')));
		$this->query->expects($this->once())->method('setLimit')->with(50);
		$this->manager->method('searchForPrincipal')->with($this->query)->willReturn([
			['calendar-uri' => 'personal', 'uri' => 'b.ics', 'type' => 'VEVENT', 'objects' => [
				['SUMMARY' => ['Second', []], 'DTSTART' => [new DateTimeImmutable('2026-12-03 20:00', $utc), []]],
			]],
			['calendar-uri' => 'personal', 'uri' => 'a.ics', 'type' => 'VEVENT', 'objects' => [
				['SUMMARY' => ['Dentist', []], 'DTSTART' => [new DateTimeImmutable('2026-12-03 19:00', $utc), []], 'DTEND' => [new DateTimeImmutable('2026-12-03 20:00', $utc), []]],
			]],
		]);
		$items = $this->call('list_events', ['from' => '2026-12-03', 'to' => '2026-12-04', 'calendar' => 'personal', 'query' => 'dent'])['structuredContent']['items'];
		$this->assertSame(['a.ics', 'b.ics'], array_column($items, 'id'));
		$this->assertSame('2026-12-03T14:00:00-05:00', $items[0]['start']);
		$this->assertSame('personal', $items[0]['calendar']);
		$this->assertFalse($items[0]['allDay']);
	}

	public function testListEventsGivesEachOccurrence(): void {
		$utc = new DateTimeZone('UTC');
		$occurrence = static fn (string $day): array => [
			'SUMMARY' => ['Standup', []],
			'DTSTART' => [new DateTimeImmutable($day . ' 14:00', $utc), []],
			'RECURRENCE-ID' => [new DateTimeImmutable($day . ' 14:00', $utc), []],
		];
		$this->manager->method('searchForPrincipal')->willReturn([
			['calendar-uri' => 'personal', 'uri' => 's.ics', 'type' => 'VEVENT', 'objects' => [$occurrence('2026-12-07'), $occurrence('2026-12-14')]],
		]);
		$items = $this->call('list_events', ['from' => '2026-12-07', 'to' => '2026-12-21'])['structuredContent']['items'];
		$this->assertSame(['s.ics', 's.ics'], array_column($items, 'id'));
		$this->assertSame([true, true], array_column($items, 'recurring'));
		$this->assertSame(['2026-12-07T09:00:00-05:00', '2026-12-14T09:00:00-05:00'], array_column($items, 'start'));
	}

	public function testListEventsRefusesAnEmptyRangeAndBadTimes(): void {
		$this->assertRefused('to must be after from', 'list_events', ['from' => '2026-12-04', 'to' => '2026-12-03']);
		$this->assertRefused('from must be an ISO 8601 date or date-time', 'list_events', ['from' => 'next week', 'to' => '2026-12-03']);
	}

	public function testListTasksHidesCompletedTasks(): void {
		$this->query->expects($this->once())->method('addType')->with('VTODO');
		$this->query->expects($this->never())->method('setTimerangeStart');
		$this->manager->method('searchForPrincipal')->willReturn([
			['calendar-uri' => 'personal', 'uri' => 'old.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => ['Old chore', []], 'STATUS' => ['COMPLETED', []]]]],
			['calendar-uri' => 'personal', 'uri' => 'milk.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => ['Buy milk', []], 'PRIORITY' => [1, []]]]],
		]);
		$items = $this->call('list_tasks')['structuredContent']['items'];
		$this->assertSame(['Buy milk'], array_column($items, 'summary'));
		$this->assertSame(1, $items[0]['priority']);
	}

	public function testListTasksReadsOpenTasksAPageAtATime(): void {
		$offsets = [];
		$this->query->expects($this->exactly(3))->method('setLimit')->with(CalendarToolProvider::TASK_PAGE);
		$this->query->method('setOffset')->willReturnCallback(function (int $offset) use (&$offsets): void {
			$offsets[] = $offset;
		});
		$task = static fn (int $n, bool $done): array => ['calendar-uri' => 'personal', 'uri' => 't' . $n . '.ics', 'type' => 'VTODO', 'objects' => [
			['SUMMARY' => ['Task ' . $n, []], 'DUE' => [new DateTimeImmutable('2026-12-01 00:00', new DateTimeZone('UTC')), []]] + ($done ? ['STATUS' => ['COMPLETED', []]] : []),
		]];
		// Two full pages of completed tasks, then a short page with the one open task.
		$this->manager->method('searchForPrincipal')->willReturnCallback(function () use (&$offsets, $task): array {
			$offset = end($offsets);
			$count = $offset < 2 * CalendarToolProvider::TASK_PAGE ? CalendarToolProvider::TASK_PAGE : 1;
			return array_map(static fn (int $n): array => $task($offset + $n, $count === CalendarToolProvider::TASK_PAGE), range(0, $count - 1));
		});
		$items = $this->call('list_tasks', ['limit' => 1])['structuredContent']['items'];
		$this->assertSame([0, CalendarToolProvider::TASK_PAGE, 2 * CalendarToolProvider::TASK_PAGE], $offsets);
		$this->assertSame(['Task 400'], array_column($items, 'summary'));
	}

	public function testListTasksKeepsTheFirstOpenTasksByDueDateAcrossPages(): void {
		$offsets = [];
		$this->query->method('setOffset')->willReturnCallback(function (int $offset) use (&$offsets): void {
			$offsets[] = $offset;
		});
		$utc = new DateTimeZone('UTC');
		$this->manager->method('searchForPrincipal')->willReturnCallback(function () use (&$offsets, $utc): array {
			if (end($offsets) > 0) {
				// The soonest task comes on the last page.
				return [['calendar-uri' => 'personal', 'uri' => 'soon.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => ['Soon', []], 'DUE' => [new DateTimeImmutable('2026-12-01', $utc), []]]]]];
			}
			return array_map(static fn (int $n): array => ['calendar-uri' => 'personal', 'uri' => 'l' . $n . '.ics', 'type' => 'VTODO', 'objects' => [
				['SUMMARY' => ['Later ' . $n, []], 'DUE' => [new DateTimeImmutable('2027-01-01', $utc), []]],
			]], range(1, CalendarToolProvider::TASK_PAGE));
		});
		$items = $this->call('list_tasks', ['limit' => 2])['structuredContent']['items'];
		$this->assertSame([0, CalendarToolProvider::TASK_PAGE], $offsets);
		$this->assertSame(['Soon', 'Later 1'], array_column($items, 'summary'));
	}

	public function testListTasksReadsTheNextPageOnlyFromCalendarsThatFilledThisOne(): void {
		$offsets = [];
		$searched = [];
		$this->query->method('setOffset')->willReturnCallback(function (int $offset) use (&$offsets): void {
			$offsets[] = $offset;
		});
		$this->query->method('addSearchCalendar')->willReturnCallback(function (string $uri) use (&$searched): void {
			$searched[] = $uri;
		});
		$task = static fn (string $calendar, int $n): array => ['calendar-uri' => $calendar, 'uri' => $calendar . $n . '.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => [$calendar . ' ' . $n, []]]]];
		$this->manager->method('searchForPrincipal')->willReturnCallback(function () use (&$offsets, $task): array {
			if (end($offsets) > 0) {
				return [$task('personal', CalendarToolProvider::TASK_PAGE)];
			}
			return [...array_map(static fn (int $n): array => $task('personal', $n), range(0, CalendarToolProvider::TASK_PAGE - 1)), $task('team', 0)];
		});
		$items = $this->call('list_tasks', ['limit' => CalendarToolProvider::MAX_LIMIT])['structuredContent']['items'];
		$this->assertSame([0, CalendarToolProvider::TASK_PAGE], $offsets);
		$this->assertSame(['personal'], $searched);
		$this->assertCount(CalendarToolProvider::MAX_LIMIT, $items);
		$this->assertContains('personal 200', array_column($items, 'summary'));
	}

	public function testListTasksStopsReadingAtTheScanBound(): void {
		$offsets = [];
		$this->query->method('setOffset')->willReturnCallback(function (int $offset) use (&$offsets): void {
			$offsets[] = $offset;
		});
		// A calendar that ignores the offset would otherwise be read forever, and give its tasks again.
		$this->manager->method('searchForPrincipal')->willReturn(array_map(
			static fn (int $n): array => ['calendar-uri' => 'personal', 'uri' => 't' . $n . '.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => ['Task ' . $n, []]]]],
			range(1, CalendarToolProvider::TASK_PAGE),
		));
		$this->assertCount(CalendarToolProvider::DEFAULT_LIMIT, array_unique(array_column($this->call('list_tasks')['structuredContent']['items'], 'id')));
		$this->assertCount(intdiv(CalendarToolProvider::TASK_SCAN_MAX, CalendarToolProvider::TASK_PAGE), $offsets);
	}

	public function testUnsafeIdsAreNotFoundWithoutACalDavCall(): void {
		$this->gateway->expects($this->never())->method('get');
		$this->gateway->expects($this->never())->method('put');
		$this->gateway->expects($this->never())->method('delete');
		foreach (['.', '..', 'a/b.ics', '../personal', '/'] as $id) {
			$this->assertRefused('Not found: event ' . $id, 'delete_event', ['calendar' => 'personal', 'id' => $id]);
			$this->assertRefused('Not found: event ' . $id, 'update_event', ['calendar' => 'personal', 'id' => $id, 'summary' => 'x']);
			$this->assertRefused('Not found: task ' . $id, 'delete_task', ['calendar' => 'personal', 'id' => $id]);
			$this->assertRefused('Not found: task ' . $id, 'update_task', ['calendar' => 'personal', 'id' => $id, 'completed' => true]);
		}
	}

	public function testObjectNames(): void {
		$this->assertTrue(CalDavGateway::isPathSegment('e1.ics'));
		$this->assertTrue(CalDavGateway::isPathSegment('...'));
		$this->assertTrue(CalDavGateway::isPathSegment('a b+c@d.ics'));
		foreach (['', '.', '..', 'a/b', '/'] as $unsafe) {
			$this->assertFalse(CalDavGateway::isPathSegment($unsafe), $unsafe);
		}
	}

	public function testListTasksWithCompleted(): void {
		$this->manager->method('searchForPrincipal')->willReturn([
			['calendar-uri' => 'personal', 'uri' => 'old.ics', 'type' => 'VTODO', 'objects' => [['SUMMARY' => ['Old chore', []], 'STATUS' => ['COMPLETED', []]]]],
		]);
		$items = $this->call('list_tasks', ['includeCompleted' => true])['structuredContent']['items'];
		$this->assertSame([true], array_column($items, 'completed'));
	}

	public function testCreateEvent(): void {
		$stored = null;
		$this->calendars['personal']->expects($this->once())->method('createFromString')
			->willReturnCallback(function (string $name, string $data) use (&$stored): void {
				$stored = [$name, $data];
			});
		$result = $this->call('create_event', ['calendar' => 'personal', 'summary' => 'Dentist', 'start' => '2026-12-03T14:00:00-05:00'])['structuredContent'];
		$this->assertIsArray($stored);
		$this->assertSame($stored[0], $result['id']);
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.ics$/', $result['id']);
		$this->assertSame('2026-12-03T15:00:00-05:00', $result['end']);
		$this->assertSame('Dentist', (string)Reader::read($stored[1])->VEVENT->SUMMARY);
	}

	public function testCreateAllDayEvent(): void {
		$result = $this->call('create_event', ['calendar' => 'personal', 'summary' => 'Holiday', 'start' => '2026-12-24'])['structuredContent'];
		$this->assertTrue($result['allDay']);
		$this->assertSame(['2026-12-24', '2026-12-25'], [$result['start'], $result['end']]);
	}

	public function testCreateTaskInACalendarWithoutTasks(): void {
		$this->calendars['personal']->method('createFromString')
			->willThrowException(new \Sabre\CalDAV\Exception\InvalidComponentType('iCalendar objects must at least have a component of type VEVENT'));
		$this->assertRefused('Calendar does not take tasks: personal', 'create_task', ['calendar' => 'personal', 'summary' => 'Buy milk']);
	}

	public function testCreateRefusesAReadOnlyCalendarAndAnEndBeforeTheStart(): void {
		$this->calendars['team']->expects($this->never())->method('createFromString');
		$this->calendars['personal']->expects($this->never())->method('createFromString');
		$this->assertRefused('Calendar is read-only: team', 'create_event', ['calendar' => 'team', 'summary' => 'x', 'start' => '2026-12-03']);
		$this->assertRefused('end must be after start', 'create_event', ['calendar' => 'personal', 'summary' => 'x', 'start' => '2026-12-03T14:00:00Z', 'end' => '2026-12-03T13:00:00Z']);
	}

	public function testCreateTask(): void {
		$this->calendars['personal']->expects($this->once())->method('createFromString');
		$result = $this->call('create_task', ['calendar' => 'personal', 'summary' => 'Buy milk', 'due' => '2026-12-05', 'priority' => 5])['structuredContent'];
		$this->assertSame(['Buy milk', '2026-12-05', 5, false], [$result['summary'], $result['due'], $result['priority'], $result['completed']]);
	}

	public function testUpdateEventChangesOnlyTheGivenFields(): void {
		$this->gateway->method('get')->with('alice', 'personal', 'e1.ics')->willReturn(['data' => self::EVENT, 'etag' => '"1"']);
		$this->gateway->expects($this->once())->method('put')
			->with('alice', 'personal', 'e1.ics', $this->callback(static fn (string $data): bool => str_contains($data, 'SUMMARY:Dentist (moved)') && str_contains($data, 'LOCATION:Main St')), '"1"')
			->willReturn(204);
		$result = $this->call('update_event', ['calendar' => 'personal', 'id' => 'e1.ics', 'summary' => 'Dentist (moved)'])['structuredContent'];
		$this->assertSame(['Dentist (moved)', 'Main St'], [$result['summary'], $result['location']]);
	}

	public function testUpdateRefusals(): void {
		$this->gateway->method('get')->willReturnMap([
			['alice', 'personal', 'e1.ics', ['data' => self::EVENT, 'etag' => '"1"']],
			['alice', 'personal', 't1.ics', ['data' => self::TASK, 'etag' => '"2"']],
			['alice', 'personal', 'gone.ics', CalDavGateway::NOT_FOUND],
		]);
		$this->gateway->method('put')->willReturn(CalDavGateway::PRECONDITION_FAILED);
		$this->assertRefused('Give at least one field to change', 'update_event', ['calendar' => 'personal', 'id' => 'e1.ics']);
		$this->assertRefused('Not found: event gone.ics', 'update_event', ['calendar' => 'personal', 'id' => 'gone.ics', 'summary' => 'x']);
		$this->assertRefused('Not found: event t1.ics', 'update_event', ['calendar' => 'personal', 'id' => 't1.ics', 'summary' => 'x']);
		$this->assertRefused('Changed by someone else, try again: e1.ics', 'update_event', ['calendar' => 'personal', 'id' => 'e1.ics', 'summary' => 'x']);
		$this->assertRefused('Calendar is read-only: team', 'update_event', ['calendar' => 'team', 'id' => 'e1.ics', 'summary' => 'x']);
	}

	public function testCompleteATask(): void {
		$this->gateway->method('get')->willReturn(['data' => self::TASK, 'etag' => '"2"']);
		$this->gateway->expects($this->once())->method('put')
			->with('alice', 'personal', 't1.ics', $this->stringContains('STATUS:COMPLETED'), '"2"')->willReturn(204);
		$result = $this->call('update_task', ['calendar' => 'personal', 'id' => 't1.ics', 'completed' => true])['structuredContent'];
		$this->assertTrue($result['completed']);
	}

	public function testDeleteEvent(): void {
		$this->gateway->method('get')->willReturn(['data' => self::EVENT, 'etag' => '"1"']);
		$this->gateway->expects($this->once())->method('delete')->with('alice', 'personal', 'e1.ics', '"1"')->willReturn(204);
		$this->assertSame(['deleted' => 'e1.ics'], $this->call('delete_event', ['calendar' => 'personal', 'id' => 'e1.ics'])['structuredContent']);
	}

	public function testDeleteRefusesTheWrongKindAndAMissingObject(): void {
		$this->gateway->method('get')->willReturnMap([
			['alice', 'personal', 'e1.ics', ['data' => self::EVENT, 'etag' => '"1"']],
			['alice', 'personal', 'gone.ics', CalDavGateway::NOT_FOUND],
		]);
		$this->gateway->expects($this->never())->method('delete');
		$this->assertRefused('Not found: task e1.ics', 'delete_task', ['calendar' => 'personal', 'id' => 'e1.ics']);
		$this->assertRefused('Not found: event gone.ics', 'delete_event', ['calendar' => 'personal', 'id' => 'gone.ics']);
	}

	/**
	 * Requirements: Bundled tools mark text by other people, and Open-world hints of bundled tools (security-model).
	 */
	public function testMarksUntrustedFieldsAndOpenWorldTools(): void {
		$marks = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->openWorld || $tool->untrusted !== []) {
				$marks[$tool->name] = [$tool->openWorld, $tool->untrusted];
			}
		}
		$this->assertSame([
			'list_calendars' => [false, ['items[].name']],
			'list_events' => [false, ['items[].summary', 'items[].location', 'items[].description']],
			'update_event' => [true, ['summary', 'location', 'description']],
			'delete_event' => [true, []],
			'list_tasks' => [false, ['items[].summary', 'items[].description']],
			'update_task' => [true, ['summary', 'description']],
			'delete_task' => [true, []],
		], $marks);
	}
}
