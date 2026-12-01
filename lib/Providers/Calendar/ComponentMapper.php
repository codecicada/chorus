<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Calendar;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\UUIDUtil;

/**
 * Maps the plain fields of the Calendar tools to and from iCalendar components (sabre/vobject,
 * which Nextcloud ships).
 *
 * Date-times are stored in UTC and returned in the user's time zone. Dates make all-day values.
 */
final class ComponentMapper {
	public function __construct(
		private DateTimeZone $userZone,
	) {
	}

	/**
	 * The component of $type that is not a recurrence exception, or null.
	 */
	public static function master(VCalendar $calendar, string $type): ?Component {
		foreach ($calendar->select($type) as $component) {
			if ($component instanceof Component && !isset($component->{'RECURRENCE-ID'})) {
				return $component;
			}
		}
		return null;
	}

	/**
	 * Rebuilds a component from one object of an OCP\Calendar search result, where a property is
	 * a [value, parameters] pair, or a list of them, and date-times are already DateTimeImmutable.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function fromSearch(string $type, array $data): Component {
		$component = self::newCalendar()->createComponent($type, null, false);
		foreach ($data as $name => $values) {
			if (!is_string($name) || !is_array($values) || !array_key_exists(0, $values)) {
				continue;
			}
			// A property that occurs once is one [value, parameters] pair; one that may repeat is a
			// list of pairs. Sub-components (VALARM) are lists of maps, without a value at index 0.
			$pairs = is_array($values[0]) ? $values : [$values];
			foreach ($pairs as $pair) {
				if (!is_array($pair) || !array_key_exists(0, $pair) || is_array($pair[0]) && !array_is_list($pair[0])) {
					continue;
				}
				[$value, $parameters] = [$pair[0], is_array($pair[1] ?? null) ? $pair[1] : []];
				if ($value instanceof \DateTimeInterface) {
					$isDate = strtoupper((string)($parameters['VALUE'] ?? '')) === 'DATE';
					$component->add($name, DateTimeImmutable::createFromInterface($value), $isDate ? ['VALUE' => 'DATE'] : []);
				} elseif (is_string($value) || is_int($value) || is_float($value) || is_array($value)) {
					$component->add($name, $value, array_filter($parameters, 'is_string', ARRAY_FILTER_USE_KEY));
				}
			}
		}
		return $component;
	}

	/**
	 * @return array{calendar: string, id: string, summary: ?string, start: ?string, end: ?string, allDay: bool, location: ?string, description: ?string, recurring: bool}
	 */
	public function eventFields(Component $event, string $calendar, string $id): array {
		$start = $this->timeOf($event, 'DTSTART');
		$end = $this->eventEnd($event, $start);
		return [
			'calendar' => $calendar,
			'id' => $id,
			'summary' => self::text($event, 'SUMMARY'),
			'start' => $start?->format($this->userZone),
			'end' => $end?->format($this->userZone),
			'allDay' => $start !== null && $start->isDate,
			'location' => self::text($event, 'LOCATION'),
			'description' => self::text($event, 'DESCRIPTION'),
			'recurring' => isset($event->RRULE) || isset($event->RDATE) || isset($event->{'RECURRENCE-ID'}),
		];
	}

	/**
	 * @return array{calendar: string, id: string, summary: ?string, start: ?string, due: ?string, priority: int, completed: bool, description: ?string}
	 */
	public function taskFields(Component $task, string $calendar, string $id): array {
		return [
			'calendar' => $calendar,
			'id' => $id,
			'summary' => self::text($task, 'SUMMARY'),
			'start' => $this->timeOf($task, 'DTSTART')?->format($this->userZone),
			'due' => $this->timeOf($task, 'DUE')?->format($this->userZone),
			'priority' => isset($task->PRIORITY) ? (int)(string)$task->PRIORITY : 0,
			'completed' => self::isCompleted($task),
			'description' => self::text($task, 'DESCRIPTION'),
		];
	}

	public static function isCompleted(Component $task): bool {
		return strtoupper((string)$task->STATUS) === 'COMPLETED' || isset($task->COMPLETED);
	}

	/**
	 * @param array{summary: string, start: TimeValue, end?: TimeValue, location?: string, description?: string} $fields
	 */
	public function newEvent(array $fields): VCalendar {
		$calendar = self::newCalendar();
		$event = $calendar->add('VEVENT', ['UID' => UUIDUtil::getUUID(), 'DTSTAMP' => self::now()]);
		$end = $fields['end'] ?? self::defaultEnd($fields['start']);
		self::checkRange($fields['start'], $end);
		$this->setTime($event, 'DTSTART', $fields['start']);
		$this->setTime($event, 'DTEND', $end);
		$this->setTexts($event, $fields, ['summary' => 'SUMMARY', 'location' => 'LOCATION', 'description' => 'DESCRIPTION']);
		return $calendar;
	}

	/**
	 * @param array{summary: string, start?: TimeValue, due?: TimeValue, priority?: int, description?: string} $fields
	 */
	public function newTask(array $fields): VCalendar {
		$calendar = self::newCalendar();
		$task = $calendar->add('VTODO', ['UID' => UUIDUtil::getUUID(), 'DTSTAMP' => self::now(), 'STATUS' => 'NEEDS-ACTION']);
		$this->applyTask($task, $fields);
		return $calendar;
	}

	/**
	 * Changes only the given fields. An empty string removes a text property.
	 *
	 * @param array{summary?: string, start?: TimeValue, end?: TimeValue, location?: string, description?: string} $fields
	 */
	public function updateEvent(Component $event, array $fields): void {
		$oldStart = $this->timeOf($event, 'DTSTART');
		$oldEnd = $this->eventEnd($event, $oldStart);
		$start = $fields['start'] ?? $oldStart;
		$end = $fields['end'] ?? null;
		if ($end === null && isset($fields['start']) && !isset($event->DURATION)) {
			$end = ($oldStart !== null && $oldEnd !== null && $oldStart->isDate === $fields['start']->isDate)
				? TimeValue::fromDateTime($fields['start']->dateTime->add($oldStart->dateTime->diff($oldEnd->dateTime)), $fields['start']->isDate)
				: self::defaultEnd($fields['start']);
		}
		if ($start !== null && $end !== null) {
			self::checkRange($start, $end);
		}
		if (isset($fields['start'])) {
			$this->setTime($event, 'DTSTART', $fields['start']);
		}
		if ($end !== null) {
			$event->remove('DURATION');
			$this->setTime($event, 'DTEND', $end);
		}
		$this->setTexts($event, $fields, ['summary' => 'SUMMARY', 'location' => 'LOCATION', 'description' => 'DESCRIPTION']);
		self::touch($event);
	}

	/**
	 * @param array{summary?: string, start?: TimeValue, due?: TimeValue, priority?: int, completed?: bool, description?: string} $fields
	 */
	public function updateTask(Component $task, array $fields): void {
		$this->applyTask($task, $fields);
		self::touch($task);
	}

	/**
	 * @param array{summary?: string, start?: TimeValue, due?: TimeValue, priority?: int, completed?: bool, description?: string} $fields
	 */
	private function applyTask(Component $task, array $fields): void {
		foreach (['start' => 'DTSTART', 'due' => 'DUE'] as $field => $property) {
			if (isset($fields[$field])) {
				$this->setTime($task, $property, $fields[$field]);
			}
		}
		$start = $this->timeOf($task, 'DTSTART');
		$due = $this->timeOf($task, 'DUE');
		if ($start !== null && $due !== null && $due->dateTime < $start->dateTime) {
			throw new InvalidToolArgumentException('due must not be before start');
		}
		if (isset($fields['priority'])) {
			$task->remove('PRIORITY');
			if ($fields['priority'] > 0) {
				$task->add('PRIORITY', $fields['priority']);
			}
		}
		if (isset($fields['completed'])) {
			$task->remove('COMPLETED');
			$task->remove('PERCENT-COMPLETE');
			$task->remove('STATUS');
			if ($fields['completed']) {
				$task->add('STATUS', 'COMPLETED');
				$task->add('COMPLETED', self::now());
				$task->add('PERCENT-COMPLETE', 100);
			} else {
				$task->add('STATUS', 'NEEDS-ACTION');
			}
		}
		$this->setTexts($task, $fields, ['summary' => 'SUMMARY', 'description' => 'DESCRIPTION']);
	}

	private function timeOf(Component $component, string $name): ?TimeValue {
		$property = $component->{$name} ?? null;
		if (!$property instanceof DateTimeProperty) {
			return null;
		}
		return TimeValue::fromDateTime($property->getDateTime($this->userZone), !$property->hasTime());
	}

	private function eventEnd(Component $event, ?TimeValue $start): ?TimeValue {
		$end = $this->timeOf($event, 'DTEND');
		if ($end !== null || $start === null) {
			return $end;
		}
		if (isset($event->DURATION)) {
			$duration = DateTimeParser::parseDuration((string)$event->DURATION);
			if ($duration instanceof DateInterval) {
				return TimeValue::fromDateTime($start->dateTime->add($duration), $start->isDate);
			}
		}
		return $start->isDate ? self::defaultEnd($start) : $start;
	}

	private function setTime(Component $component, string $name, TimeValue $value): void {
		$component->remove($name);
		if ($value->isDate) {
			$component->add($name, $value->dateTime, ['VALUE' => 'DATE']);
		} else {
			$component->add($name, $value->dateTime->setTimezone(new DateTimeZone('UTC')));
		}
	}

	/**
	 * @param array<string, mixed> $fields
	 * @param array<string, string> $properties field => property
	 */
	private function setTexts(Component $component, array $fields, array $properties): void {
		foreach ($properties as $field => $property) {
			if (!array_key_exists($field, $fields)) {
				continue;
			}
			$component->remove($property);
			if (is_string($fields[$field]) && $fields[$field] !== '') {
				$component->add($property, $fields[$field]);
			}
		}
	}

	private static function text(Component $component, string $name): ?string {
		return isset($component->{$name}) ? (string)$component->{$name} : null;
	}

	private static function defaultEnd(TimeValue $start): TimeValue {
		return TimeValue::fromDateTime($start->dateTime->add(new DateInterval($start->isDate ? 'P1D' : 'PT1H')), $start->isDate);
	}

	private static function checkRange(TimeValue $start, TimeValue $end): void {
		if ($start->isDate !== $end->isDate) {
			throw new InvalidToolArgumentException('start and end must both be dates or both date-times');
		}
		if ($end->dateTime <= $start->dateTime) {
			throw new InvalidToolArgumentException('end must be after start');
		}
	}

	private static function touch(Component $component): void {
		$component->remove('DTSTAMP');
		$component->add('DTSTAMP', self::now());
		$component->remove('LAST-MODIFIED');
		$component->add('LAST-MODIFIED', self::now());
		$sequence = isset($component->SEQUENCE) ? (int)(string)$component->SEQUENCE : 0;
		$component->remove('SEQUENCE');
		$component->add('SEQUENCE', $sequence + 1);
	}

	private static function newCalendar(): VCalendar {
		return new VCalendar(['PRODID' => '-//Chorus//Calendar provider//EN']);
	}

	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('now', new DateTimeZone('UTC'));
	}
}
