<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Calendar;

use DateTimeZone;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Providers\Calendar\ComponentMapper;
use OCA\Chorus\Providers\Calendar\TimeValue;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Component\VTodo;
use Sabre\VObject\Reader;

class ComponentMapperTest extends TestCase {
	private DateTimeZone $zone;
	private ComponentMapper $mapper;

	protected function setUp(): void {
		$this->zone = new DateTimeZone('America/New_York');
		$this->mapper = new ComponentMapper($this->zone);
	}

	private function time(string $raw): TimeValue {
		return TimeValue::parse('t', $raw, $this->zone);
	}

	private function event(string $lines): VEvent {
		$calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:u1\r\nDTSTAMP:20261201T000000Z\r\n" . $lines . "END:VEVENT\r\nEND:VCALENDAR\r\n");
		$this->assertInstanceOf(VCalendar::class, $calendar);
		$event = ComponentMapper::master($calendar, 'VEVENT');
		$this->assertInstanceOf(VEvent::class, $event);
		return $event;
	}

	private function task(string $lines): VTodo {
		$calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VTODO\r\nUID:t1\r\nDTSTAMP:20261201T000000Z\r\n" . $lines . "END:VTODO\r\nEND:VCALENDAR\r\n");
		$this->assertInstanceOf(VCalendar::class, $calendar);
		$task = ComponentMapper::master($calendar, 'VTODO');
		$this->assertInstanceOf(VTodo::class, $task);
		return $task;
	}

	public function testEventFieldsOfATimedEvent(): void {
		$event = $this->event("SUMMARY:Dentist\r\nLOCATION:Main St\r\nDTSTART:20261203T190000Z\r\nDTEND:20261203T200000Z\r\n");
		$this->assertSame([
			'calendar' => 'personal',
			'id' => 'u1.ics',
			'summary' => 'Dentist',
			'start' => '2026-12-03T14:00:00-05:00',
			'end' => '2026-12-03T15:00:00-05:00',
			'allDay' => false,
			'location' => 'Main St',
			'description' => null,
			'recurring' => false,
		], $this->mapper->eventFields($event, 'personal', 'u1.ics'));
	}

	public function testEventFieldsOfAnAllDayRecurringEvent(): void {
		$event = $this->event("SUMMARY:Standup\r\nDTSTART;VALUE=DATE:20261207\r\nRRULE:FREQ=WEEKLY\r\n");
		$fields = $this->mapper->eventFields($event, 'personal', 'u1.ics');
		$this->assertTrue($fields['allDay']);
		$this->assertSame('2026-12-07', $fields['start']);
		$this->assertSame('2026-12-08', $fields['end']);
		$this->assertTrue($fields['recurring']);
	}

	public function testEventEndFromDuration(): void {
		$event = $this->event("SUMMARY:Call\r\nDTSTART;TZID=America/New_York:20261203T090000\r\nDURATION:PT30M\r\n");
		$this->assertSame('2026-12-03T09:30:00-05:00', $this->mapper->eventFields($event, 'personal', 'u1.ics')['end']);
	}

	public function testMasterSkipsRecurrenceExceptions(): void {
		$calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\nUID:u1\r\nRECURRENCE-ID:20261214T190000Z\r\nDTSTART:20261214T200000Z\r\nSUMMARY:moved\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nUID:u1\r\nDTSTART:20261207T190000Z\r\nSUMMARY:master\r\nRRULE:FREQ=WEEKLY\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
		$this->assertInstanceOf(VCalendar::class, $calendar);
		$this->assertSame('master', (string)ComponentMapper::master($calendar, 'VEVENT')?->SUMMARY);
		$this->assertNull(ComponentMapper::master($calendar, 'VTODO'));
	}

	public function testNewTimedEventLastsOneHour(): void {
		$calendar = $this->mapper->newEvent(['summary' => 'Dentist', 'start' => $this->time('2026-12-03T14:00:00-05:00')]);
		$event = ComponentMapper::master($calendar, 'VEVENT');
		$this->assertInstanceOf(VEvent::class, $event);
		$this->assertNotSame('', (string)$event->UID);
		$this->assertSame('20261203T190000Z', (string)$event->DTSTART);
		$fields = $this->mapper->eventFields($event, 'personal', 'x.ics');
		$this->assertSame('2026-12-03T15:00:00-05:00', $fields['end']);
		$this->assertSame([], $calendar->validate());
	}

	public function testNewAllDayEventLastsOneDay(): void {
		$calendar = $this->mapper->newEvent(['summary' => 'Holiday', 'start' => $this->time('2026-12-24'), 'location' => 'Home']);
		$event = ComponentMapper::master($calendar, 'VEVENT');
		$this->assertInstanceOf(VEvent::class, $event);
		$this->assertSame('20261224', (string)$event->DTSTART);
		$this->assertSame('20261225', (string)$event->DTEND);
		$fields = $this->mapper->eventFields($event, 'personal', 'x.ics');
		$this->assertTrue($fields['allDay']);
		$this->assertSame('Home', $fields['location']);
	}

	public function testRefusesAnEndThatIsNotAfterTheStart(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('end must be after start');
		$this->mapper->newEvent(['summary' => 'x', 'start' => $this->time('2026-12-03T14:00:00Z'), 'end' => $this->time('2026-12-03T14:00:00Z')]);
	}

	public function testRefusesMixingADateAndADateTime(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('start and end must both be dates or both date-times');
		$this->mapper->newEvent(['summary' => 'x', 'start' => $this->time('2026-12-03'), 'end' => $this->time('2026-12-04T10:00:00Z')]);
	}

	public function testUpdateChangesOnlyTheGivenFields(): void {
		$event = $this->event("SUMMARY:Dentist\r\nLOCATION:Main St\r\nDTSTART:20261203T190000Z\r\nDTEND:20261203T200000Z\r\nX-CUSTOM:keep me\r\nSEQUENCE:2\r\n");
		$this->mapper->updateEvent($event, ['summary' => 'Dentist (moved)']);
		$fields = $this->mapper->eventFields($event, 'personal', 'u1.ics');
		$this->assertSame('Dentist (moved)', $fields['summary']);
		$this->assertSame('Main St', $fields['location']);
		$this->assertSame('2026-12-03T14:00:00-05:00', $fields['start']);
		$this->assertSame('keep me', (string)$event->{'X-CUSTOM'});
		$this->assertSame('3', (string)$event->SEQUENCE);
	}

	public function testUpdateOfTheStartKeepsTheDuration(): void {
		$event = $this->event("SUMMARY:Dentist\r\nDTSTART:20261203T190000Z\r\nDTEND:20261203T193000Z\r\n");
		$this->mapper->updateEvent($event, ['start' => $this->time('2026-12-04T10:00:00-05:00')]);
		$fields = $this->mapper->eventFields($event, 'personal', 'u1.ics');
		$this->assertSame('2026-12-04T10:30:00-05:00', $fields['end']);
	}

	public function testUpdateWithAnEmptyStringRemovesTheProperty(): void {
		$event = $this->event("SUMMARY:Dentist\r\nLOCATION:Main St\r\nDTSTART:20261203T190000Z\r\n");
		$this->mapper->updateEvent($event, ['location' => '']);
		$this->assertNull($this->mapper->eventFields($event, 'personal', 'u1.ics')['location']);
	}

	public function testFromSearchOfAnExpandedOccurrence(): void {
		$utc = new DateTimeZone('UTC');
		$event = ComponentMapper::fromSearch('VEVENT', [
			'UID' => [['u1', []]],
			'SUMMARY' => [['Standup', []]],
			'DTSTART' => [[new \DateTimeImmutable('2026-12-14 14:00', $utc), []]],
			'DTEND' => [[new \DateTimeImmutable('2026-12-14 14:15', $utc), []]],
			'RECURRENCE-ID' => [[new \DateTimeImmutable('2026-12-14 14:00', $utc), []]],
			'VALARM' => [['ACTION' => [['DISPLAY', []]]]],
		]);
		$fields = $this->mapper->eventFields($event, 'personal', 'u1.ics');
		$this->assertSame('Standup', $fields['summary']);
		$this->assertSame('2026-12-14T09:00:00-05:00', $fields['start']);
		$this->assertSame('2026-12-14T09:15:00-05:00', $fields['end']);
		$this->assertTrue($fields['recurring']);
	}

	public function testFromSearchOfAnAllDayEvent(): void {
		$event = ComponentMapper::fromSearch('VEVENT', [
			'SUMMARY' => [['Holiday', []]],
			'DTSTART' => [[new \DateTimeImmutable('2026-12-24 00:00', new DateTimeZone('UTC')), ['VALUE' => 'DATE']]],
		]);
		$fields = $this->mapper->eventFields($event, 'personal', 'h.ics');
		$this->assertTrue($fields['allDay']);
		$this->assertSame('2026-12-24', $fields['start']);
		$this->assertSame('2026-12-25', $fields['end']);
	}

	public function testTaskFields(): void {
		$task = $this->task("SUMMARY:Buy milk\r\nDUE;VALUE=DATE:20261205\r\nPRIORITY:1\r\n");
		$this->assertSame([
			'calendar' => 'personal',
			'id' => 't1.ics',
			'summary' => 'Buy milk',
			'start' => null,
			'due' => '2026-12-05',
			'priority' => 1,
			'completed' => false,
			'description' => null,
		], $this->mapper->taskFields($task, 'personal', 't1.ics'));
	}

	public function testNewTask(): void {
		$calendar = $this->mapper->newTask(['summary' => 'Buy milk', 'due' => $this->time('2026-12-05T17:00:00-05:00'), 'priority' => 5]);
		$task = ComponentMapper::master($calendar, 'VTODO');
		$this->assertInstanceOf(VTodo::class, $task);
		$this->assertSame('NEEDS-ACTION', (string)$task->STATUS);
		$fields = $this->mapper->taskFields($task, 'personal', 'x.ics');
		$this->assertSame('2026-12-05T17:00:00-05:00', $fields['due']);
		$this->assertSame(5, $fields['priority']);
		$this->assertSame([], $calendar->validate());
	}

	public function testCompleteAndReopenATask(): void {
		$task = $this->task("SUMMARY:Buy milk\r\nSTATUS:NEEDS-ACTION\r\n");
		$this->mapper->updateTask($task, ['completed' => true]);
		$this->assertSame('COMPLETED', (string)$task->STATUS);
		$this->assertNotNull($task->COMPLETED);
		$this->assertTrue($this->mapper->taskFields($task, 'personal', 't1.ics')['completed']);

		$this->mapper->updateTask($task, ['completed' => false, 'priority' => 0]);
		$this->assertSame('NEEDS-ACTION', (string)$task->STATUS);
		$this->assertNull($task->COMPLETED);
		$this->assertNull($task->PRIORITY);
		$this->assertFalse($this->mapper->taskFields($task, 'personal', 't1.ics')['completed']);
	}
}
