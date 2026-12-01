<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Chorus\Provider\InvalidToolArgumentException;

/**
 * An ISO 8601 date (all-day) or date-time, as tools take and return them.
 */
final class TimeValue {
	private const DATE = '/^\d{4}-\d{2}-\d{2}$/';
	private const DATE_TIME = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/';

	private function __construct(
		public readonly DateTimeImmutable $dateTime,
		public readonly bool $isDate,
	) {
	}

	public static function fromDateTime(DateTimeImmutable $dateTime, bool $isDate): self {
		return new self($dateTime, $isDate);
	}

	/**
	 * A date-time without an offset is read in $userZone. A date is midnight in $userZone.
	 */
	public static function parse(string $argument, mixed $raw, DateTimeZone $userZone): self {
		$error = new InvalidToolArgumentException($argument . ' must be an ISO 8601 date or date-time');
		if (!is_string($raw)) {
			throw $error;
		}
		$isDate = preg_match(self::DATE, $raw) === 1;
		if (!$isDate && preg_match(self::DATE_TIME, $raw) !== 1) {
			throw $error;
		}
		$dateTime = DateTimeImmutable::createFromFormat(
			$isDate ? '!Y-m-d' : self::formatOf($raw),
			$raw,
			$userZone,
		);
		$errors = DateTimeImmutable::getLastErrors();
		if ($dateTime === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
			throw $error;
		}
		return new self($dateTime, $isDate);
	}

	/**
	 * A date as YYYY-MM-DD, a date-time in $zone with its offset.
	 */
	public function format(DateTimeZone $zone): string {
		return $this->isDate
			? $this->dateTime->format('Y-m-d')
			: $this->dateTime->setTimezone($zone)->format(DATE_ATOM);
	}

	private static function formatOf(string $raw): string {
		$time = substr($raw, 11);
		$format = '!Y-m-d\TH:i';
		if (preg_match('/^\d{2}:\d{2}:\d{2}\.\d+/', $time) === 1) {
			$format .= ':s.u';
		} elseif (preg_match('/^\d{2}:\d{2}:\d{2}/', $time) === 1) {
			$format .= ':s';
		}
		if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $raw) === 1) {
			$format .= 'P';
		}
		return $format;
	}
}
