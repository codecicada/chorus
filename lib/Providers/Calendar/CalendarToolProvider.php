<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Calendar;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\Calendar\Exceptions\CalendarException;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use OCP\IDateTimeZone;
use Sabre\CalDAV\Exception\InvalidComponentType;
use Sabre\DAV\Exception as DavException;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\ParseException;
use Sabre\VObject\Reader;

/**
 * Events and tasks in the user's calendars.
 *
 * Lists and creates go through the public OCP\Calendar API. OCP\Calendar has no update or
 * delete, so those go through CalDavGateway, the only class here that uses dav app internals.
 */
class CalendarToolProvider implements IToolProvider {
	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT = 200;
	/** Tasks read per calendar in one search while listing open tasks. */
	public const TASK_PAGE = 200;
	/** Offset at which listing open tasks stops reading, so at most this many tasks per calendar. */
	public const TASK_SCAN_MAX = 5000;

	private const EVENT_TEXTS = ['summary', 'location', 'description'];
	private const EVENT_TIMES = ['start', 'end'];
	private const TASK_TEXTS = ['summary', 'description'];
	private const TASK_TIMES = ['start', 'due'];

	public function __construct(
		private IManager $calendarManager,
		private CalDavGateway $gateway,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$calendar = ['type' => 'string', 'minLength' => 1, 'description' => 'Calendar id from calendar_list_calendars, for example "personal".'];
		$eventId = ['type' => 'string', 'minLength' => 1, 'description' => 'Event id from calendar_list_events.'];
		$taskId = ['type' => 'string', 'minLength' => 1, 'description' => 'Task id from calendar_list_tasks.'];
		$time = static fn (string $what): array => [
			'type' => 'string',
			'description' => $what . ': an ISO 8601 date-time with offset, for example "2026-12-03T14:00:00-05:00", or a date such as "2026-12-03".',
		];
		$text = static fn (string $what): array => ['type' => 'string', 'description' => $what];
		$summary = ['type' => 'string', 'minLength' => 1, 'description' => 'Title.'];
		$query = $text('Text to look for in the title, location or description.');
		$limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'At most this many results. Default 50.'];
		$priority = ['type' => 'integer', 'minimum' => 0, 'maximum' => 9, 'description' => '1 (highest) to 9 (lowest), 0 for none.'];
		$eventFields = [
			'summary' => $summary,
			'start' => $time('Start. A date makes an all-day event'),
			'end' => $time('End. Defaults to one hour after a date-time start, one day after a date'),
			'location' => $text('Location.'),
			'description' => $text('Description.'),
		];
		$taskFields = [
			'summary' => $summary,
			'start' => $time('Start'),
			'due' => $time('Due'),
			'priority' => $priority,
			'description' => $text('Description.'),
		];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_calendars', 'List calendars',
				'List the user\'s calendars, including calendars shared with them, and whether each one is writable.',
				$object([], []), readOnly: true,
				untrusted: ['items[].name'],
			),
			new ToolDefinition(
				'list_events', 'List events',
				'List the events that overlap a time range, sorted by start. Each occurrence of a recurring event is its own item, with the id of its series.',
				$object(['from' => $time('Range start'), 'to' => $time('Range end'), 'calendar' => $calendar, 'query' => $query, 'limit' => $limit], ['from', 'to']),
				readOnly: true,
				untrusted: ['items[].summary', 'items[].location', 'items[].description'],
				loggedArguments: ['calendar'],
			),
			new ToolDefinition(
				'create_event', 'Create an event',
				'Create an event. Attendees and alarms are not supported.',
				$object(['calendar' => $calendar] + $eventFields, ['calendar', 'summary', 'start']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['calendar'],
			),
			new ToolDefinition(
				'update_event', 'Update an event',
				'Change the given fields of an event and keep the rest. An empty location or description removes it. For a recurring event, this changes the whole series. If you organise it and it has attendees, Nextcloud sends them the change, by email for external ones.',
				$object(['calendar' => $calendar, 'id' => $eventId] + $eventFields, ['calendar', 'id']),
				destructive: true, idempotent: true,
				openWorld: true,
				untrusted: ['summary', 'location', 'description'],
				loggedArguments: ['calendar', 'id'],
			),
			new ToolDefinition(
				'delete_event', 'Delete an event',
				'Delete an event, or a whole recurring series. It moves to the calendar trash bin. If the event has attendees, Nextcloud sends them a cancellation, by email for external ones; for an invitation, the organiser gets your decline.',
				$object(['calendar' => $calendar, 'id' => $eventId], ['calendar', 'id']),
				destructive: true,
				openWorld: true,
				loggedArguments: ['calendar', 'id'],
			),
			new ToolDefinition(
				'list_tasks', 'List tasks',
				'List tasks (to-dos), open ones only unless includeCompleted is true.',
				$object(['calendar' => $calendar, 'query' => $query, 'includeCompleted' => ['type' => 'boolean', 'description' => 'Also list completed tasks.'], 'limit' => $limit], []),
				readOnly: true,
				untrusted: ['items[].summary', 'items[].description'],
				loggedArguments: ['calendar'],
			),
			new ToolDefinition(
				'create_task', 'Create a task',
				'Create a task (to-do).',
				$object(['calendar' => $calendar] + $taskFields, ['calendar', 'summary']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['calendar'],
			),
			new ToolDefinition(
				'update_task', 'Update a task',
				'Change the given fields of a task and keep the rest. Set completed to true to complete it, false to reopen it. If the task has attendees, Nextcloud sends them the change.',
				$object(['calendar' => $calendar, 'id' => $taskId] + $taskFields + ['completed' => ['type' => 'boolean', 'description' => 'Whether the task is done.']], ['calendar', 'id']),
				destructive: true, idempotent: true,
				openWorld: true,
				untrusted: ['summary', 'description'],
				loggedArguments: ['calendar', 'id'],
			),
			new ToolDefinition(
				'delete_task', 'Delete a task',
				'Delete a task. It moves to the calendar trash bin. If the task has attendees, Nextcloud sends them a cancellation.',
				$object(['calendar' => $calendar, 'id' => $taskId], ['calendar', 'id']),
				destructive: true,
				openWorld: true,
				loggedArguments: ['calendar', 'id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		$mapper = new ComponentMapper($zone);
		$call = new CalendarCall($userId, $arguments, $zone);

		return match ($name) {
			'list_calendars' => $this->listCalendars($userId),
			'list_events' => $this->listEvents($call, $mapper),
			'create_event' => $this->create($call, $mapper, 'VEVENT'),
			'update_event' => $this->update($call, $mapper, 'VEVENT'),
			'delete_event' => $this->delete($call, 'VEVENT'),
			'list_tasks' => $this->listTasks($call, $mapper),
			'create_task' => $this->create($call, $mapper, 'VTODO'),
			'update_task' => $this->update($call, $mapper, 'VTODO'),
			'delete_task' => $this->delete($call, 'VTODO'),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	private function listCalendars(string $userId): ToolResult {
		$items = array_map(static fn (ICalendar $calendar): array => [
			'id' => $calendar->getUri(),
			'name' => $calendar->getDisplayName() ?? $calendar->getUri(),
			'color' => $calendar->getDisplayColor(),
			'writable' => self::isWritable($calendar),
			'shared' => $calendar instanceof ICalendarIsShared && $calendar->isShared(),
		], $this->calendars($userId));
		return ToolResult::list($items);
	}

	private function listEvents(CalendarCall $call, ComponentMapper $mapper): ToolResult {
		$from = $call->time('from');
		$to = $call->time('to');
		if ($from === null || $to === null) {
			throw new InvalidToolArgumentException('Missing required argument: ' . ($from === null ? 'from' : 'to'));
		}
		if ($to->dateTime <= $from->dateTime) {
			throw new InvalidToolArgumentException('to must be after from');
		}
		$limit = $call->limit();
		$query = $this->query($call, 'VEVENT');
		$query->setTimerangeStart($from->dateTime);
		$query->setTimerangeEnd($to->dateTime);
		$query->setLimit($limit);

		$events = [];
		foreach ($this->calendarManager->searchForPrincipal($query) as $result) {
			foreach (self::objectsOf($result, 'VEVENT') as [$calendarUri, $id, $data]) {
				$events[] = $mapper->eventFields(ComponentMapper::fromSearch('VEVENT', $data), $calendarUri, $id);
			}
		}
		usort($events, static fn (array $a, array $b): int => self::sortKey($a['start']) <=> self::sortKey($b['start']));
		return ToolResult::list(array_slice($events, 0, $limit));
	}

	private function listTasks(CalendarCall $call, ComponentMapper $mapper): ToolResult {
		$limit = $call->limit();
		$includeCompleted = $call->bool('includeCompleted') ?? false;
		$query = $this->query($call, 'VTODO');
		if ($includeCompleted) {
			$query->setLimit($limit);
			return ToolResult::list(self::firstTasks($this->tasksOf($this->calendarManager->searchForPrincipal($query), $mapper, true), $limit));
		}

		// The search cannot leave completed tasks out, so read the tasks a page at a time and keep
		// only the first $limit open ones. The limit and offset apply to each calendar, so the next
		// page asks only the calendars that filled this one. Reading stops after TASK_SCAN_MAX tasks
		// per calendar.
		$tasks = [];
		$seen = [];
		for ($offset = 0; $offset < self::TASK_SCAN_MAX; $offset += self::TASK_PAGE) {
			$query->setLimit(self::TASK_PAGE);
			$query->setOffset($offset);
			$rows = [];
			$page = [];
			foreach ($this->calendarManager->searchForPrincipal($query) as $result) {
				$calendarUri = is_array($result) ? ($result['calendar-uri'] ?? null) : null;
				if (!is_string($calendarUri)) {
					continue;
				}
				$rows[$calendarUri] = ($rows[$calendarUri] ?? 0) + 1;
				// A calendar that pages badly must not give the same task twice.
				$id = $result['uri'] ?? null;
				$key = $calendarUri . '/' . (is_string($id) ? $id : '');
				if (!isset($seen[$key])) {
					$seen[$key] = true;
					$page[] = $result;
				}
			}
			$tasks = self::firstTasks([...$tasks, ...$this->tasksOf($page, $mapper, false)], $limit);
			$more = array_keys(array_filter($rows, static fn (int $count): bool => $count >= self::TASK_PAGE));
			if ($more === []) {
				break;
			}
			$query = $this->query($call, 'VTODO', array_map('strval', $more));
		}
		return ToolResult::list($tasks);
	}

	/**
	 * @param array<array-key, mixed> $results results of IManager::searchForPrincipal()
	 * @return list<array<string, mixed>>
	 */
	private function tasksOf(array $results, ComponentMapper $mapper, bool $includeCompleted): array {
		$tasks = [];
		foreach ($results as $result) {
			if (!is_array($result)) {
				continue;
			}
			foreach (self::objectsOf($result, 'VTODO') as [$calendarUri, $id, $data]) {
				$component = ComponentMapper::fromSearch('VTODO', $data);
				if ($includeCompleted || !ComponentMapper::isCompleted($component)) {
					$tasks[] = $mapper->taskFields($component, $calendarUri, $id);
				}
			}
		}
		return $tasks;
	}

	/**
	 * The first $limit tasks by due date (tasks without one last), then by summary.
	 *
	 * @param list<array<string, mixed>> $tasks
	 * @return list<array<string, mixed>>
	 */
	private static function firstTasks(array $tasks, int $limit): array {
		usort($tasks, static fn (array $a, array $b): int => self::taskKey($a) <=> self::taskKey($b));
		return array_slice($tasks, 0, $limit);
	}

	/**
	 * @param array<string, mixed> $task
	 * @return array{bool, int, string}
	 */
	private static function taskKey(array $task): array {
		$due = is_string($task['due'] ?? null) ? $task['due'] : null;
		return [$due === null, self::sortKey($due), (string)($task['summary'] ?? '')];
	}

	private function create(CalendarCall $call, ComponentMapper $mapper, string $type): ToolResult {
		$calendar = $this->writableCalendar($call);
		$texts = $type === 'VEVENT' ? self::EVENT_TEXTS : self::TASK_TEXTS;
		$times = $type === 'VEVENT' ? self::EVENT_TIMES : self::TASK_TIMES;
		$fields = $call->fields($texts, $times, $type === 'VTODO');
		if ($type === 'VEVENT' && !isset($fields['start'])) {
			throw new InvalidToolArgumentException('Missing required argument: start');
		}
		if (!isset($fields['summary']) || $fields['summary'] === '') {
			throw new InvalidToolArgumentException('Missing required argument: summary');
		}
		/** @psalm-suppress ArgumentTypeCoercion checked above */
		$vcalendar = $type === 'VEVENT' ? $mapper->newEvent($fields) : $mapper->newTask($fields);
		$component = ComponentMapper::master($vcalendar, $type);
		if ($component === null) {
			throw new \LogicException('The mapper built no ' . $type);
		}
		$id = $component->UID . '.ics';
		try {
			$calendar->createFromString($id, $vcalendar->serialize());
		} catch (InvalidComponentType) {
			// The calendar's supported-calendar-component-set leaves this type out.
			throw new InvalidToolArgumentException('Calendar does not take ' . self::noun($type) . 's: ' . $calendar->getUri());
		} catch (CalendarException|DavException $e) {
			return ToolResult::error('Could not save the ' . self::noun($type) . ': ' . $e->getMessage());
		}
		return ToolResult::data(self::fieldsOf($mapper, $type, $component, $calendar->getUri(), $id));
	}

	private function update(CalendarCall $call, ComponentMapper $mapper, string $type): ToolResult {
		$calendar = $this->writableCalendar($call);
		$id = $call->requiredString('id');
		$texts = $type === 'VEVENT' ? self::EVENT_TEXTS : self::TASK_TEXTS;
		$times = $type === 'VEVENT' ? self::EVENT_TIMES : self::TASK_TIMES;
		$fields = $call->fields($texts, $times, $type === 'VTODO');
		if ($fields === []) {
			throw new InvalidToolArgumentException('Give at least one field to change');
		}
		if (isset($fields['summary']) && $fields['summary'] === '') {
			throw new InvalidToolArgumentException('summary must not be empty');
		}
		[$vcalendar, $component, $etag] = $this->load($call->userId, $calendar->getUri(), $id, $type);
		if ($type === 'VEVENT') {
			$mapper->updateEvent($component, $fields);
		} else {
			$mapper->updateTask($component, $fields);
		}
		$status = $this->gateway->put($call->userId, $calendar->getUri(), $id, $vcalendar->serialize(), $etag);
		$this->checkWrite($status, $type, $calendar->getUri(), $id);
		return ToolResult::data(self::fieldsOf($mapper, $type, $component, $calendar->getUri(), $id));
	}

	private function delete(CalendarCall $call, string $type): ToolResult {
		$calendar = $this->writableCalendar($call);
		$id = $call->requiredString('id');
		[, , $etag] = $this->load($call->userId, $calendar->getUri(), $id, $type);
		$status = $this->gateway->delete($call->userId, $calendar->getUri(), $id, $etag);
		$this->checkWrite($status, $type, $calendar->getUri(), $id);
		return ToolResult::data(['deleted' => $id]);
	}

	/**
	 * @return array{VCalendar, \Sabre\VObject\Component, string}
	 */
	private function load(string $userId, string $calendarUri, string $id, string $type): array {
		$notFound = new InvalidToolArgumentException('Not found: ' . self::noun($type) . ' ' . $id);
		if (!CalDavGateway::isPathSegment($id)) {
			// Such an id would name the calendar, the calendar home or no object at all.
			throw $notFound;
		}
		$object = $this->gateway->get($userId, $calendarUri, $id);
		if ($object === CalDavGateway::NOT_FOUND) {
			throw $notFound;
		}
		if (is_int($object)) {
			throw new InvalidToolArgumentException('Could not read the ' . self::noun($type) . ' ' . $id . ' (HTTP ' . $object . ')');
		}
		try {
			$vcalendar = Reader::read($object['data']);
		} catch (ParseException) {
			throw $notFound;
		}
		$component = $vcalendar instanceof VCalendar ? ComponentMapper::master($vcalendar, $type) : null;
		if (!$vcalendar instanceof VCalendar || $component === null) {
			throw $notFound;
		}
		return [$vcalendar, $component, $object['etag']];
	}

	private function checkWrite(int $status, string $type, string $calendarUri, string $id): void {
		if ($status >= 200 && $status < 300) {
			return;
		}
		throw new InvalidToolArgumentException(match ($status) {
			CalDavGateway::PRECONDITION_FAILED => 'Changed by someone else, try again: ' . $id,
			CalDavGateway::NOT_FOUND => 'Not found: ' . self::noun($type) . ' ' . $id,
			403 => 'Calendar is read-only: ' . $calendarUri,
			default => 'Could not save the ' . self::noun($type) . ' ' . $id . ' (HTTP ' . $status . ')',
		});
	}

	/**
	 * @param list<string>|null $calendarUris the calendars to search, in place of the `calendar` argument
	 */
	private function query(CalendarCall $call, string $type, ?array $calendarUris = null): \OCP\Calendar\ICalendarQuery {
		$query = $this->calendarManager->newQuery(self::principal($call->userId));
		if ($calendarUris !== null) {
			foreach ($calendarUris as $calendarUri) {
				$query->addSearchCalendar($calendarUri);
			}
		} else {
			$calendarUri = $call->string('calendar');
			if ($calendarUri !== null) {
				$query->addSearchCalendar($this->calendar($call->userId, $calendarUri)->getUri());
			}
		}
		$pattern = $call->string('query');
		if ($pattern !== null && $pattern !== '') {
			$query->setSearchPattern($pattern);
			foreach ($type === 'VEVENT' ? ['SUMMARY', 'LOCATION', 'DESCRIPTION'] : ['SUMMARY', 'DESCRIPTION'] as $property) {
				$query->addSearchProperty($property);
			}
		}
		$query->addType($type);
		return $query;
	}

	/**
	 * @return list<ICalendar> the user's calendars, without those in the trash bin
	 */
	private function calendars(string $userId, ?string $uri = null): array {
		$calendars = $this->calendarManager->getCalendarsForPrincipal(self::principal($userId), $uri === null ? [] : [$uri]);
		return array_values(array_filter(
			$calendars,
			static fn (ICalendar $calendar): bool => !$calendar->isDeleted() && ($uri === null || $calendar->getUri() === $uri),
		));
	}

	private function calendar(string $userId, string $uri): ICalendar {
		return $this->calendars($userId, $uri)[0] ?? throw new InvalidToolArgumentException('Not found: calendar ' . $uri);
	}

	private function writableCalendar(CalendarCall $call): ICreateFromString {
		$uri = $call->requiredString('calendar');
		$calendar = $this->calendar($call->userId, $uri);
		if (!$calendar instanceof ICreateFromString || !self::isWritable($calendar)) {
			throw new InvalidToolArgumentException('Calendar is read-only: ' . $uri);
		}
		return $calendar;
	}

	private static function isWritable(ICalendar $calendar): bool {
		return $calendar instanceof ICalendarIsWritable && $calendar->isWritable();
	}

	/**
	 * @param array<array-key, mixed> $result one result of IManager::searchForPrincipal()
	 * @return list<array{string, string, array<string, mixed>}> [calendar uri, object uri, parsed component]
	 */
	private static function objectsOf(array $result, string $type): array {
		$calendarUri = $result['calendar-uri'] ?? null;
		$id = $result['uri'] ?? null;
		$objects = $result['objects'] ?? null;
		if (!is_string($calendarUri) || !is_string($id) || !is_array($objects) || strtoupper((string)($result['type'] ?? $type)) !== $type) {
			return [];
		}
		$found = [];
		foreach ($objects as $data) {
			if (is_array($data)) {
				/** @var array<string, mixed> $data */
				$found[] = [$calendarUri, $id, $data];
			}
		}
		return $found;
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function fieldsOf(ComponentMapper $mapper, string $type, \Sabre\VObject\Component $component, string $calendarUri, string $id): array {
		return $type === 'VEVENT' ? $mapper->eventFields($component, $calendarUri, $id) : $mapper->taskFields($component, $calendarUri, $id);
	}

	private static function sortKey(?string $time): int {
		if ($time === null) {
			return PHP_INT_MAX;
		}
		$timestamp = strtotime($time);
		return $timestamp === false ? PHP_INT_MAX : $timestamp;
	}

	private static function noun(string $type): string {
		return $type === 'VEVENT' ? 'event' : 'task';
	}

	private static function principal(string $userId): string {
		return 'principals/users/' . $userId;
	}
}
