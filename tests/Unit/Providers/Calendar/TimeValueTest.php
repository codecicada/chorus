<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Calendar;

use DateTimeZone;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Providers\Calendar\TimeValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimeValueTest extends TestCase {
	private DateTimeZone $userZone;

	protected function setUp(): void {
		$this->userZone = new DateTimeZone('America/New_York');
	}

	public function testDateTimeWithOffset(): void {
		$value = TimeValue::parse('start', '2026-12-03T14:00:00-05:00', $this->userZone);
		$this->assertFalse($value->isDate);
		$this->assertSame('2026-12-03T19:00:00+00:00', $value->dateTime->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM));
	}

	public function testDateTimeInUtc(): void {
		$value = TimeValue::parse('start', '2026-12-03T19:00:00Z', $this->userZone);
		$this->assertSame('2026-12-03T14:00:00-05:00', $value->format($this->userZone));
	}

	public function testDateTimeWithoutOffsetIsReadInTheUserZone(): void {
		$value = TimeValue::parse('start', '2026-07-01T09:30', $this->userZone);
		$this->assertSame('2026-07-01T09:30:00-04:00', $value->format($this->userZone));
	}

	public function testDate(): void {
		$value = TimeValue::parse('start', '2026-12-24', $this->userZone);
		$this->assertTrue($value->isDate);
		$this->assertSame('2026-12-24', $value->format($this->userZone));
	}

	public function testFormatsInTheGivenZone(): void {
		$value = TimeValue::parse('start', '2026-12-03T14:00:00+01:00', $this->userZone);
		$this->assertSame('2026-12-03T08:00:00-05:00', $value->format($this->userZone));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function badValues(): array {
		return [
			'words' => ['next week'],
			'impossible date' => ['2026-02-30'],
			'impossible time' => ['2026-12-03T25:00:00Z'],
			'no separator' => ['2026-12-03 14:00'],
			'trailing text' => ['2026-12-03T14:00:00Zfoo'],
			'empty' => [''],
			'number' => [20261203],
		];
	}

	#[DataProvider('badValues')]
	public function testRefusesAnythingElse(mixed $raw): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('from must be an ISO 8601 date or date-time');
		TimeValue::parse('from', $raw, $this->userZone);
	}
}
