<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Contacts;

use OCA\Chorus\Provider\InvalidToolArgumentException;

/**
 * Maps the plain fields of the Contacts tools to and from the vCard property arrays of
 * OCP\IAddressBook (search() results and createOrUpdate() input).
 */
final class ContactFields {
	/** field => [vCard property, is a list] */
	public const PROPERTIES = [
		'name' => ['FN', false],
		'emails' => ['EMAIL', true],
		'phones' => ['TEL', true],
		'organization' => ['ORG', false],
		'title' => ['TITLE', false],
		'note' => ['NOTE', false],
		'birthday' => ['BDAY', false],
	];

	/**
	 * @param array<array-key, mixed> $card one contact as OCP\IAddressBook returns it
	 * @return array{addressBook: string, id: string, name: ?string, emails: list<string>, phones: list<string>, organization: ?string, title: ?string, note: ?string, birthday: ?string}
	 */
	public static function fromCard(array $card, string $addressBook): array {
		return [
			'addressBook' => $addressBook,
			'id' => self::text($card['URI'] ?? null) ?? '',
			'name' => self::text($card['FN'] ?? null),
			'emails' => self::texts($card['EMAIL'] ?? []),
			'phones' => self::texts($card['TEL'] ?? []),
			'organization' => self::organization($card['ORG'] ?? null),
			'title' => self::text($card['TITLE'] ?? null),
			'note' => self::text($card['NOTE'] ?? null),
			'birthday' => self::birthday($card['BDAY'] ?? null),
		];
	}

	/**
	 * The createOrUpdate() properties for the given fields. An empty string or list becomes an
	 * empty list, which removes the property. A new name also sets N.
	 *
	 * @param array<string, mixed> $arguments
	 * @return array<string, string|list<string>>
	 */
	public static function toProperties(array $arguments): array {
		$properties = [];
		foreach (self::PROPERTIES as $field => [$property, $isList]) {
			if (!array_key_exists($field, $arguments)) {
				continue;
			}
			$value = $arguments[$field];
			if ($isList) {
				if (!is_array($value) || !array_is_list($value) || array_filter($value, static fn ($v): bool => !is_string($v)) !== []) {
					throw new InvalidToolArgumentException($field . ' must be a list of strings');
				}
				$properties[$property] = array_values(array_filter($value, static fn (string $v): bool => trim($v) !== ''));
				continue;
			}
			if (!is_string($value)) {
				throw new InvalidToolArgumentException($field . ' must be a string');
			}
			if ($value === '') {
				$properties[$property] = [];
				continue;
			}
			if ($field === 'birthday') {
				self::checkDate($value);
			}
			$properties[$property] = $value;
			if ($field === 'name') {
				$properties['N'] = self::structuredName($value);
			}
		}
		return $properties;
	}

	private static function checkDate(string $value): void {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			throw new InvalidToolArgumentException('birthday must be an ISO 8601 date');
		}
	}

	/**
	 * "Ada King Lovelace" gives N "Lovelace;Ada King;;;": the last word is the family name.
	 */
	private static function structuredName(string $name): string {
		$words = preg_split('/\s+/', trim($name)) ?: [];
		$family = count($words) > 1 ? array_pop($words) : '';
		return self::escape($family) . ';' . self::escape(implode(' ', $words)) . ';;;';
	}

	private static function escape(string $value): string {
		return str_replace([';', ','], ['\;', '\,'], $value);
	}

	private static function text(mixed $value): ?string {
		if (is_array($value)) {
			$value = $value[0] ?? null;
		}
		return is_string($value) && $value !== '' ? $value : null;
	}

	/**
	 * @return list<string>
	 */
	private static function texts(mixed $values): array {
		$found = [];
		foreach (is_array($values) ? $values : [$values] as $value) {
			if (is_array($value)) {
				$value = $value['value'] ?? null;
			}
			if (is_string($value) && $value !== '') {
				$found[] = $value;
			}
		}
		return $found;
	}

	private static function organization(mixed $value): ?string {
		$text = self::text($value);
		// ORG is structured (name;unit;...): keep the parts that are set.
		return $text === null ? null : implode(', ', array_filter(explode(';', $text), static fn (string $p): bool => $p !== ''));
	}

	private static function birthday(mixed $value): ?string {
		$text = self::text($value);
		if ($text !== null && preg_match('/^(\d{4})-?(\d{2})-?(\d{2})$/', $text, $m) === 1) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return $text;
	}
}
