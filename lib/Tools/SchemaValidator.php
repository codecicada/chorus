<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tools;

/**
 * Validates tool arguments against the subset of JSON Schema that Chorus enforces:
 * type, required, properties, additionalProperties, items, enum, minLength, maxLength,
 * minimum, maximum, minItems and maxItems. Other keywords are ignored, as JSON Schema does.
 *
 * Values are what json_decode(..., true) gives, so an empty PHP array stands for both `{}` and
 * `[]`, and an integer may arrive as a float with no fraction.
 */
class SchemaValidator {
	/** @var array<string, string> type name => how a message names it */
	private const TYPES = [
		'string' => 'a string',
		'integer' => 'an integer',
		'number' => 'a number',
		'boolean' => 'a boolean',
		'object' => 'an object',
		'array' => 'an array',
		'null' => 'null',
	];

	private const COUNTS = ['minLength', 'maxLength', 'minItems', 'maxItems'];
	private const BOUNDS = ['minimum', 'maximum'];

	/**
	 * @param array<array-key, mixed> $schema
	 * @return ?string why the schema is malformed, or null when Chorus can enforce it
	 */
	public function check(array $schema, string $path = ''): ?string {
		$fail = static fn (string $message): string => ($path === '' ? '' : $path . ': ') . $message;
		if (!self::isObject($schema)) {
			return $fail('schema must be an object');
		}

		if (array_key_exists('type', $schema)) {
			$types = is_array($schema['type']) ? $schema['type'] : [$schema['type']];
			if ($types === [] || !array_is_list($types) || array_filter($types, static fn (mixed $t): bool => !is_string($t) || !isset(self::TYPES[$t])) !== []) {
				return $fail('type must be a type name or a list of them');
			}
		}
		if (array_key_exists('required', $schema)) {
			$required = $schema['required'];
			if (!is_array($required) || !array_is_list($required) || array_filter($required, static fn (mixed $k): bool => !is_string($k)) !== []) {
				return $fail('required must be a list of strings');
			}
		}
		if (array_key_exists('enum', $schema)) {
			if (!is_array($schema['enum']) || $schema['enum'] === [] || !array_is_list($schema['enum'])) {
				return $fail('enum must be a non-empty list');
			}
		}
		foreach (self::COUNTS as $keyword) {
			if (array_key_exists($keyword, $schema) && (!is_int($schema[$keyword]) || $schema[$keyword] < 0)) {
				return $fail($keyword . ' must be a non-negative integer');
			}
		}
		foreach (self::BOUNDS as $keyword) {
			if (array_key_exists($keyword, $schema) && !is_int($schema[$keyword]) && !is_float($schema[$keyword])) {
				return $fail($keyword . ' must be a number');
			}
		}

		if (array_key_exists('properties', $schema)) {
			if (!is_array($schema['properties']) || !self::isObject($schema['properties'])) {
				return $fail('properties must be an object');
			}
			foreach ($schema['properties'] as $name => $child) {
				$childPath = self::join($path, (string)$name);
				if (!is_array($child)) {
					return $childPath . ': schema must be an object';
				}
				$reason = $this->check($child, $childPath);
				if ($reason !== null) {
					return $reason;
				}
			}
		}
		if (array_key_exists('additionalProperties', $schema)) {
			$additional = $schema['additionalProperties'];
			if (!is_bool($additional) && !is_array($additional)) {
				return $fail('additionalProperties must be a boolean or a schema');
			}
			if (is_array($additional)) {
				$reason = $this->check($additional, self::join($path, 'additionalProperties'));
				if ($reason !== null) {
					return $reason;
				}
			}
		}
		if (array_key_exists('items', $schema)) {
			if (!is_array($schema['items']) || !self::isObject($schema['items'])) {
				return $fail('items must be a schema');
			}
			$reason = $this->check($schema['items'], self::join($path, 'items'));
			if ($reason !== null) {
				return $reason;
			}
		}
		return null;
	}

	/**
	 * @param array<array-key, mixed> $schema a schema that check() accepts
	 * @param array<array-key, mixed> $arguments
	 * @return ?string the first violation as a message for the model, or null when the arguments are valid
	 */
	public function validate(array $schema, array $arguments): ?string {
		return $this->validateValue($schema, $arguments, '');
	}

	/**
	 * @param array<array-key, mixed> $schema
	 */
	private function validateValue(array $schema, mixed $value, string $path): ?string {
		$name = $path === '' ? 'arguments' : $path;

		if (isset($schema['type'])) {
			$types = (array)$schema['type'];
			$matches = array_filter($types, static fn (string $type): bool => self::isType($value, $type));
			if ($matches === []) {
				return $name . ' must be ' . implode(' or ', array_map(static fn (string $type): string => self::TYPES[$type], $types));
			}
		}

		if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
			return $name . ' must be one of: ' . implode(', ', array_map(
				static fn (mixed $v): string => json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) ?: 'null',
				$schema['enum'],
			));
		}

		if (is_string($value)) {
			$length = mb_strlen($value, 'UTF-8');
			if (isset($schema['minLength']) && $length < $schema['minLength']) {
				return $name . ' must be at least ' . $schema['minLength'] . ' characters long';
			}
			if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
				return $name . ' must be at most ' . $schema['maxLength'] . ' characters long';
			}
		}

		if (is_int($value) || is_float($value)) {
			if (isset($schema['minimum']) && $value < $schema['minimum']) {
				return $name . ' must be at least ' . self::number($schema['minimum']);
			}
			if (isset($schema['maximum']) && $value > $schema['maximum']) {
				return $name . ' must be at most ' . self::number($schema['maximum']);
			}
		}

		if (is_array($value) && array_is_list($value)) {
			$count = count($value);
			if (isset($schema['minItems']) && $count < $schema['minItems']) {
				return $name . ' must have at least ' . $schema['minItems'] . ' items';
			}
			if (isset($schema['maxItems']) && $count > $schema['maxItems']) {
				return $name . ' must have at most ' . $schema['maxItems'] . ' items';
			}
			if (isset($schema['items']) && is_array($schema['items'])) {
				foreach ($value as $index => $item) {
					$error = $this->validateValue($schema['items'], $item, $path . '[' . $index . ']');
					if ($error !== null) {
						return $error;
					}
				}
			}
		}

		if (is_array($value) && self::isObject($value)) {
			return $this->validateObject($schema, $value, $path);
		}
		return null;
	}

	/**
	 * @param array<array-key, mixed> $schema
	 * @param array<array-key, mixed> $value
	 */
	private function validateObject(array $schema, array $value, string $path): ?string {
		foreach ($schema['required'] ?? [] as $key) {
			if (!array_key_exists($key, $value)) {
				return 'Missing required argument: ' . self::join($path, $key);
			}
		}

		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
		foreach ($properties as $key => $child) {
			if (array_key_exists($key, $value) && is_array($child)) {
				$error = $this->validateValue($child, $value[$key], self::join($path, (string)$key));
				if ($error !== null) {
					return $error;
				}
			}
		}

		$additional = $schema['additionalProperties'] ?? true;
		if ($additional === true) {
			return null;
		}
		foreach ($value as $key => $item) {
			if (array_key_exists($key, $properties)) {
				continue;
			}
			$childPath = self::join($path, (string)$key);
			if ($additional === false) {
				return 'Unknown argument: ' . $childPath;
			}
			if (is_array($additional)) {
				$error = $this->validateValue($additional, $item, $childPath);
				if ($error !== null) {
					return $error;
				}
			}
		}
		return null;
	}

	private static function isType(mixed $value, string $type): bool {
		return match ($type) {
			'string' => is_string($value),
			'integer' => is_int($value) || (is_float($value) && is_finite($value) && floor($value) === $value),
			'number' => is_int($value) || is_float($value),
			'boolean' => is_bool($value),
			'object' => is_array($value) && self::isObject($value),
			'array' => is_array($value) && array_is_list($value),
			'null' => $value === null,
			default => false,
		};
	}

	/**
	 * An empty array is an empty object as much as an empty list.
	 *
	 * @param array<array-key, mixed> $value
	 */
	private static function isObject(array $value): bool {
		return $value === [] || !array_is_list($value);
	}

	private static function join(string $path, string $key): string {
		return $path === '' ? $key : $path . '.' . $key;
	}

	private static function number(int|float $n): string {
		return json_encode($n, JSON_PRESERVE_ZERO_FRACTION) ?: (string)$n;
	}
}
