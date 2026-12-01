<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

use OCA\Chorus\Tools\SchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaValidatorTest extends TestCase {
	/**
	 * @param array<string, mixed> $properties
	 * @param list<string> $required
	 * @return array<string, mixed>
	 */
	private static function object(array $properties, array $required = [], array $extra = []): array {
		$schema = ['type' => 'object', 'properties' => $properties] + $extra;
		if ($required !== []) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	/**
	 * @return array<string, array{array<string, mixed>, array<string, mixed>, ?string}>
	 */
	public static function arguments(): array {
		$text = self::object(['text' => ['type' => 'string']], ['text']);
		$limit = ['limit' => ['type' => ['integer', 'null']]];
		$nested = self::object(['items' => [
			'type' => 'array',
			'items' => self::object(['name' => ['type' => 'string']], ['name']),
		]]);
		return [
			'valid' => [$text, ['text' => 'a'], null],
			'missing' => [$text, [], 'Missing required argument: text'],
			'null required' => [$text, ['text' => null], 'text must be a string'],
			'wrong type' => [$text, ['text' => 3], 'text must be a string'],
			'integer' => [self::object(['n' => ['type' => 'integer']]), ['n' => 'x'], 'n must be an integer'],
			'number' => [self::object(['n' => ['type' => 'number']]), ['n' => '1'], 'n must be a number'],
			'number accepts an int' => [self::object(['n' => ['type' => 'number']]), ['n' => 1], null],
			'boolean' => [self::object(['b' => ['type' => 'boolean']]), ['b' => 1], 'b must be a boolean'],
			'object' => [self::object(['o' => ['type' => 'object']]), ['o' => [1, 2]], 'o must be an object'],
			'array' => [self::object(['a' => ['type' => 'array']]), ['a' => ['k' => 1]], 'a must be an array'],
			'null' => [self::object(['z' => ['type' => 'null']]), ['z' => 0], 'z must be null'],
			'type list' => [self::object($limit), ['limit' => 'ten'], 'limit must be an integer or null'],
			'type list accepts null' => [self::object($limit), ['limit' => null], null],
			'whole float as integer' => [self::object(['n' => ['type' => 'integer']]), ['n' => 5.0], null],
			'fraction is not an integer' => [self::object(['n' => ['type' => 'integer']]), ['n' => 5.5], 'n must be an integer'],
			'empty list as object' => [self::object(['o' => ['type' => 'object']]), ['o' => []], null],
			'empty list as array' => [self::object(['a' => ['type' => 'array']]), ['a' => []], null],
			'nested path' => [$nested, ['items' => [['name' => 'a'], ['name' => 1]]], 'items[1].name must be a string'],
			'nested missing' => [$nested, ['items' => [[]]], 'Missing required argument: items[0].name'],
			'enum' => [self::object(['sort' => ['enum' => ['name', 'date']]]), ['sort' => 'size'], 'sort must be one of: "name", "date"'],
			'enum match' => [self::object(['sort' => ['enum' => ['name', 3]]]), ['sort' => 3], null],
			'enum is strict' => [self::object(['sort' => ['enum' => [3]]]), ['sort' => '3'], 'sort must be one of: 3'],
			'max length in code points' => [self::object(['t' => ['maxLength' => 3]]), ['t' => 'äöüß'], 't must be at most 3 characters long'],
			'max length fits' => [self::object(['t' => ['maxLength' => 4]]), ['t' => 'äöüß'], null],
			'min length' => [self::object(['t' => ['minLength' => 2]]), ['t' => 'a'], 't must be at least 2 characters long'],
			'minimum' => [self::object(['n' => ['minimum' => 1]]), ['n' => 0], 'n must be at least 1'],
			'maximum' => [self::object(['n' => ['maximum' => 10]]), ['n' => 10.5], 'n must be at most 10'],
			'max items' => [self::object(['tags' => ['type' => 'array', 'maxItems' => 2]]), ['tags' => ['a', 'b', 'c']], 'tags must have at most 2 items'],
			'min items' => [self::object(['tags' => ['minItems' => 1]]), ['tags' => []], 'tags must have at least 1 items'],
			'extra allowed by default' => [$text, ['text' => 'a', 'extra' => 1], null],
			'extra refused' => [self::object(['text' => ['type' => 'string']], [], ['additionalProperties' => false]), ['text' => 'a', 'extra' => 1], 'Unknown argument: extra'],
			'extra checked against a schema' => [self::object([], [], ['additionalProperties' => ['type' => 'integer']]), ['x' => 'a'], 'x must be an integer'],
			'unknown keyword ignored' => [self::object(['t' => ['type' => 'string', 'pattern' => '^a']]), ['t' => 'b'], null],
			'string keyword ignored for a number' => [self::object(['t' => ['maxLength' => 1]]), ['t' => 300], null],
			'number keyword ignored for a string' => [self::object(['t' => ['minimum' => 5]]), ['t' => 'a'], null],
			'required before properties' => [self::object(['a' => ['type' => 'string'], 'b' => ['type' => 'string']], ['b']), ['a' => 1], 'Missing required argument: b'],
			'properties in schema order' => [self::object(['a' => ['type' => 'string'], 'b' => ['type' => 'string']]), ['b' => 1, 'a' => 1], 'a must be a string'],
		];
	}

	/**
	 * @param array<string, mixed> $schema
	 * @param array<string, mixed> $arguments
	 */
	#[DataProvider('arguments')]
	public function testValidatesArguments(array $schema, array $arguments, ?string $expected): void {
		$this->assertSame($expected, (new SchemaValidator())->validate($schema, $arguments));
	}

	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function schemas(): array {
		return [
			'valid' => [self::object(['t' => ['type' => 'string', 'maxLength' => 3]], ['t']), true],
			'pattern is ignored' => [self::object(['t' => ['type' => 'string', 'pattern' => '^a']]), true],
			'type list' => [self::object(['t' => ['type' => ['string', 'null']]]), true],
			'type is a number' => [self::object(['t' => ['type' => 5]]), false],
			'unknown type name' => [self::object(['t' => ['type' => 'text']]), false],
			'empty type list' => [self::object(['t' => ['type' => []]]), false],
			'required is a string' => [['type' => 'object', 'required' => 'x'], false],
			'properties is a list' => [['type' => 'object', 'properties' => [['type' => 'string']]], false],
			'property schema is not an object' => [self::object(['t' => 'string']), false],
			'negative minLength' => [self::object(['t' => ['minLength' => -1]]), false],
			'maxItems is a float' => [self::object(['t' => ['maxItems' => 1.5]]), false],
			'minimum is a string' => [self::object(['t' => ['minimum' => '1']]), false],
			'empty enum' => [self::object(['t' => ['enum' => []]]), false],
			'items is a list' => [self::object(['t' => ['items' => [['type' => 'string']]]]), false],
			'additionalProperties is a string' => [['type' => 'object', 'additionalProperties' => 'no'], false],
			'nested malformed' => [self::object(['a' => ['type' => 'array', 'items' => self::object(['b' => ['type' => 7]])]]), false],
		];
	}

	/**
	 * @param array<string, mixed> $schema
	 */
	#[DataProvider('schemas')]
	public function testChecksSchemas(array $schema, bool $valid): void {
		$reason = (new SchemaValidator())->check($schema);

		if ($valid) {
			$this->assertNull($reason);
		} else {
			$this->assertIsString($reason);
		}
	}

	public function testNamesTheMalformedKeywordAndPath(): void {
		$schema = self::object(['a' => ['type' => 'array', 'items' => self::object(['b' => ['type' => 7]])]]);

		$this->assertSame('a.items.b: type must be a type name or a list of them', (new SchemaValidator())->check($schema));
	}
}
