<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Tables;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Tables\Db\Column;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Turns cell values between the form clients see and the form Tables' RowService takes.
 *
 * RowService stores null, or an empty value, when it cannot parse one, and only logs it. So every
 * value is checked here first, against the column's type and limits, and the error names the column.
 */
class CellValues {
	/** Tables' UsergroupType constants, by the names clients use. */
	private const MEMBER_TYPES = ['user' => 0, 'group' => 1, 'team' => 2];

	public function __construct(
		private IUserManager $users,
		private IGroupManager $groups,
	) {
	}

	/** "text/line", "number", "selection/multi": the column's type and, if it has one, its subtype. */
	public static function kind(Column $column): string {
		$subtype = (string)$column->getSubtype();
		return $column->getType() . ($subtype === '' ? '' : '/' . $subtype);
	}

	public static function isWritable(Column $column): bool {
		return in_array(self::kind($column), [
			'text/line', 'text/long', 'text/rich', 'text/link', 'number', 'number/progress', 'number/stars',
			'datetime', 'datetime/date', 'datetime/time', 'selection', 'selection/multi', 'selection/check', 'usergroup',
		], true);
	}

	/**
	 * A stored value as clients see it. RowService returns the cells of a row it just wrote as they
	 * were sent to it, so this takes those forms too. A type Chorus does not know is passed through.
	 */
	public function read(Column $column, mixed $value): mixed {
		if ($value === null || $value === '') {
			return match (self::kind($column)) {
				'selection/multi', 'usergroup' => [],
				default => null,
			};
		}
		return match (self::kind($column)) {
			'text/link' => self::readLink($value),
			'number' => is_numeric($value) ? self::rounded((float)$value, $column) : $value,
			'number/progress', 'number/stars' => is_numeric($value) ? (int)$value : $value,
			'selection' => self::option($column, $value),
			'selection/multi' => is_array($value) ? array_values(array_map(static fn (mixed $id): mixed => self::option($column, $id), $value)) : $value,
			'selection/check' => $value === true || $value === 'true',
			'usergroup' => is_array($value) ? array_values(array_map(self::readMember(...), $value)) : $value,
			default => $value,
		};
	}

	/**
	 * A client's value in the form RowService takes, or an error that names the column.
	 */
	public function write(Column $column, mixed $value, bool $mandatory): mixed {
		if (!self::isWritable($column)) {
			throw self::invalid($column, 'has the type ' . self::kind($column) . ', which Chorus can read but not write');
		}
		$kind = self::kind($column);
		if ($value === null || $value === '' || $value === []) {
			if ($mandatory && $kind !== 'selection/check') {
				throw self::invalid($column, 'is mandatory and cannot be empty');
			}
			if ($value === null) {
				return match ($kind) {
					// Tables' uniqueness check takes a string, and stores progress and stars as 0.
					'text/line', 'text/long', 'text/rich' => '',
					'number/progress', 'number/stars' => 0,
					'selection/multi', 'usergroup' => [],
					'selection/check' => false,
					default => null,
				};
			}
		}
		return match ($kind) {
			'text/line', 'text/long', 'text/rich' => self::text($column, $value),
			'text/link' => self::link($column, $value),
			'number' => self::number($column, $value),
			'number/progress' => self::integer($column, $value, 100),
			'number/stars' => self::integer($column, $value, 5),
			'datetime' => self::dateTime($column, $value, 'Y-m-d H:i', 'YYYY-MM-DD HH:MM'),
			'datetime/date' => self::dateTime($column, $value, 'Y-m-d', 'YYYY-MM-DD'),
			'datetime/time' => self::dateTime($column, $value, 'H:i', 'HH:MM'),
			'selection' => self::optionId($column, $value),
			'selection/multi' => self::optionIds($column, $value),
			'selection/check' => is_bool($value) ? $value : throw self::invalid($column, 'must be true or false'),
			'usergroup' => $this->members($column, $value),
		};
	}

	/**
	 * Whether a row holds the value that was sent. Tables compares old and new loosely and keeps the
	 * old value when PHP finds them equal, such as the text "1.0" and "1", or no number and 0.
	 */
	public function isSaved(Column $column, mixed $stored, mixed $sent): bool {
		$stored = $this->read($column, $stored);
		$sent = $this->read($column, $sent);
		if (self::kind($column) === 'usergroup' && is_array($stored) && is_array($sent)) {
			$ids = static function (array $members): array {
				$keys = array_map(static fn (array $member): string => $member['type'] . ':' . $member['id'], $members);
				sort($keys);
				return $keys;
			};
			return $ids($stored) === $ids($sent);
		}
		return $stored === $sent;
	}

	private static function invalid(Column $column, string $problem): InvalidToolArgumentException {
		return new InvalidToolArgumentException(RowColumns::label($column) . ' ' . $problem);
	}

	private static function rounded(float $value, Column $column): int|float {
		$decimals = (int)$column->getNumberDecimals();
		return $decimals === 0 ? (int)$value : round($value, $decimals);
	}

	private static function readLink(mixed $value): mixed {
		$link = is_string($value) ? json_decode($value, true) : null;
		if (!is_array($link)) {
			return $value;
		}
		$url = $link['value'] ?? $link['resourceUrl'] ?? null;
		return ['title' => $link['title'] ?? $url, 'url' => $url];
	}

	/**
	 * @return array{id: mixed, label: ?string} label is null for an option the column no longer has
	 */
	private static function option(Column $column, mixed $id): array {
		foreach ($column->getSelectionOptionsArray() ?? [] as $option) {
			if (is_numeric($id) && $option['id'] === (int)$id) {
				return ['id' => $option['id'], 'label' => $option['label']];
			}
		}
		return ['id' => is_numeric($id) ? (int)$id : $id, 'label' => null];
	}

	/**
	 * @param array{id: string, type: int, displayName?: string} $member
	 * @return array{type: string, id: string, displayName?: string}
	 */
	private static function readMember(array $member): array {
		$type = array_search($member['type'], self::MEMBER_TYPES, true);
		return ['type' => $type === false ? (string)$member['type'] : $type, 'id' => $member['id']]
			+ (isset($member['displayName']) ? ['displayName' => $member['displayName']] : []);
	}

	private static function text(Column $column, mixed $value): string {
		if (!is_string($value)) {
			throw self::invalid($column, 'must be a string');
		}
		$max = $column->getTextMaxLength();
		if ($max !== null && mb_strlen($value) > $max) {
			throw self::invalid($column, 'must be at most ' . $max . ' characters');
		}
		return $value;
	}

	private static function link(Column $column, mixed $value): ?string {
		if ($value === '') {
			return null;
		}
		$url = is_array($value) ? ($value['url'] ?? null) : $value;
		$title = is_array($value) ? ($value['title'] ?? $url) : $url;
		if (!is_string($url) || !is_string($title) || filter_var($url, FILTER_VALIDATE_URL) === false
			|| !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
			throw self::invalid($column, 'must be an http or https URL, or {"title", "url"} with one');
		}
		// Tables reads any value of the form "text (http...)" as an exported link, even inside JSON.
		if (str_contains($title, ' (http')) {
			throw self::invalid($column, 'cannot have a link title that contains " (http"');
		}
		$providers = array_filter(explode(',', (string)$column->getTextAllowedPattern()));
		if ($providers !== [] && !in_array('url', $providers, true)) {
			throw self::invalid($column, 'does not accept plain URLs, only links from: ' . implode(', ', $providers));
		}
		// The form Tables' web interface sends; Tables stores it as a link of its "url" provider.
		return json_encode(['title' => $title, 'resourceUrl' => $url], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}

	private static function number(Column $column, mixed $value): int|float {
		if (!is_int($value) && !is_float($value)) {
			throw self::invalid($column, 'must be a number');
		}
		$decimals = (int)$column->getNumberDecimals();
		if (round((float)$value, $decimals) !== (float)$value) {
			throw self::invalid($column, $decimals === 0 ? 'must be a whole number' : 'must have at most ' . $decimals . ' decimals');
		}
		$min = $column->getNumberMin();
		$max = $column->getNumberMax();
		if ($min !== null && $value < $min) {
			throw self::invalid($column, 'must be at least ' . $min);
		}
		if ($max !== null && $value > $max) {
			throw self::invalid($column, 'must be at most ' . $max);
		}
		return $value;
	}

	private static function integer(Column $column, mixed $value, int $max): int {
		if (!is_int($value) || $value < 0 || $value > $max) {
			throw self::invalid($column, 'must be a whole number from 0 to ' . $max);
		}
		return $value;
	}

	private static function dateTime(Column $column, mixed $value, string $format, string $name): ?string {
		if ($value === '') {
			return null;
		}
		$parsed = is_string($value) ? \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('UTC')) : false;
		if ($parsed === false || $parsed->format($format) !== $value) {
			throw self::invalid($column, 'must be a valid ' . $name);
		}
		return $value;
	}

	/** The id of an option given by id, by label, or as {"id"} the way rows return it. */
	private static function optionId(Column $column, mixed $value): ?int {
		if ($value === '') {
			return null;
		}
		$wanted = is_array($value) ? ($value['id'] ?? null) : $value;
		$options = $column->getSelectionOptionsArray() ?? [];
		$ids = [];
		foreach ($options as $option) {
			if (is_int($wanted) ? $option['id'] === $wanted : $option['label'] === $wanted) {
				$ids[] = $option['id'];
			}
		}
		if (count($ids) > 1) {
			throw self::invalid($column, 'has several options "' . $wanted . '": use one of the ids ' . implode(', ', $ids));
		}
		if ($ids === []) {
			throw self::invalid($column, 'has no such option; its options are in tables_list_columns');
		}
		return $ids[0];
	}

	/**
	 * @return list<int>
	 */
	private static function optionIds(Column $column, mixed $value): array {
		if (!is_array($value) || !array_is_list($value)) {
			throw self::invalid($column, 'must be a list of option ids or labels');
		}
		$ids = array_values(array_unique(array_map(static fn (mixed $item): int => self::optionId($column, $item === '' ? null : $item), $value)));
		sort($ids);
		return $ids;
	}

	/**
	 * Checks what the column accepts and that users and groups exist. Tables checks teams itself.
	 *
	 * @return list<array{id: string, type: int}>
	 */
	private function members(Column $column, mixed $value): array {
		$items = is_array($value) && !array_is_list($value) ? [$value] : $value;
		if (!is_array($items)) {
			throw self::invalid($column, 'must be a list of {"type": "user", "group" or "team", "id"}');
		}
		$allowed = array_keys(array_filter([
			'user' => (bool)$column->getUsergroupSelectUsers(),
			'group' => (bool)$column->getUsergroupSelectGroups(),
			'team' => (bool)$column->getUsergroupSelectTeams(),
		]));
		$members = [];
		foreach ($items as $item) {
			$type = is_array($item) ? ($item['type'] ?? null) : null;
			$id = is_array($item) ? ($item['id'] ?? null) : null;
			if (!is_string($type) || !isset(self::MEMBER_TYPES[$type]) || !is_string($id) || $id === '') {
				throw self::invalid($column, 'must be a list of {"type": "user", "group" or "team", "id"}');
			}
			if (!in_array($type, $allowed, true)) {
				throw self::invalid($column, 'does not accept the type ' . $type);
			}
			// Nextcloud finds a user in any letter case, so store the id it knows them by.
			$known = match ($type) {
				'user' => $this->users->get($id)?->getUID(),
				'group' => $this->groups->get($id)?->getGID(),
				'team' => $id,
			};
			if ($known === null) {
				throw self::invalid($column, 'names an unknown ' . $type . ': ' . $id);
			}
			$members[$type . ':' . $known] = ['id' => $known, 'type' => self::MEMBER_TYPES[$type]];
		}
		if (count($members) > 1 && !$column->getUsergroupMultipleItems()) {
			throw self::invalid($column, 'accepts one entry only');
		}
		return array_values($members);
	}
}
