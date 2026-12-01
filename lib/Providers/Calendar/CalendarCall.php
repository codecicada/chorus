<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Calendar;

use DateTimeZone;
use OCA\Chorus\Provider\InvalidToolArgumentException;

/**
 * The arguments of one Calendar tool call, read with the messages the tools give.
 *
 * Chorus checks the arguments against each tool's schema before the provider runs (contract
 * 0.4.0). These checks repeat the types so the provider stays correct with an older Chorus.
 */
final class CalendarCall {
	/**
	 * @param array<string, mixed> $arguments
	 */
	public function __construct(
		public readonly string $userId,
		private array $arguments,
		private DateTimeZone $zone,
	) {
	}

	public function string(string $key): ?string {
		$value = $this->arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}

	public function requiredString(string $key): string {
		$value = $this->string($key);
		if ($value === null || $value === '') {
			throw new InvalidToolArgumentException('Missing required argument: ' . $key);
		}
		return $value;
	}

	public function bool(string $key): ?bool {
		$value = $this->arguments[$key] ?? null;
		if ($value !== null && !is_bool($value)) {
			throw new InvalidToolArgumentException($key . ' must be a boolean');
		}
		return $value;
	}

	public function time(string $key): ?TimeValue {
		$value = $this->arguments[$key] ?? null;
		return $value === null ? null : TimeValue::parse($key, $value, $this->zone);
	}

	public function limit(): int {
		$value = $this->arguments['limit'] ?? CalendarToolProvider::DEFAULT_LIMIT;
		if (!is_int($value) || $value < 1 || $value > CalendarToolProvider::MAX_LIMIT) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to ' . CalendarToolProvider::MAX_LIMIT);
		}
		return $value;
	}

	/**
	 * The fields given among $texts and $times, and for tasks `priority` and `completed`.
	 *
	 * @param list<string> $texts
	 * @param list<string> $times
	 * @return array<string, string|TimeValue|int|bool>
	 */
	public function fields(array $texts, array $times, bool $task): array {
		$fields = [];
		foreach ($texts as $key) {
			if (array_key_exists($key, $this->arguments)) {
				$fields[$key] = $this->string($key) ?? '';
			}
		}
		foreach ($times as $key) {
			$time = $this->time($key);
			if ($time !== null) {
				$fields[$key] = $time;
			}
		}
		if ($task) {
			$priority = $this->arguments['priority'] ?? null;
			if ($priority !== null) {
				if (!is_int($priority) || $priority < 0 || $priority > 9) {
					throw new InvalidToolArgumentException('priority must be an integer from 0 to 9');
				}
				$fields['priority'] = $priority;
			}
			$completed = $this->bool('completed');
			if ($completed !== null) {
				$fields['completed'] = $completed;
			}
		}
		return $fields;
	}
}
