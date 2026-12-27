<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Log;

use OCA\Chorus\Log\LoggedValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: tool-call-log, "Target".
 */
class LoggedValuesTest extends TestCase {
	/** @return iterable<string, array{mixed, mixed}> */
	public static function values(): iterable {
		yield 'text' => ['/Notes/a.md', '/Notes/a.md'];
		yield 'integer' => [42, 42];
		yield 'zero' => [0, 0];
		yield 'boolean' => [false, false];
		yield 'whole float, an integer in JSON Schema' => [12.0, 12];
		yield 'list of integers' => [[1, 2], [1, 2]];
		yield 'list with a nested object' => [[1, ['secret' => 'x']], [1]];
		yield 'eleven items' => [range(1, 11), [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, '…']];
		yield 'control characters' => ["/a\r\n\x00b\x1b[31m", '/a b [31m'];
		yield 'line separator' => ["a\u{2028}b", 'a b'];
		yield 'text that changes direction' => ["invoice\u{202E}fdp.exe", 'invoicefdp.exe'];
		yield '200 characters of several bytes' => [str_repeat('é', 200), str_repeat('é', 200)];
		yield '201 characters of several bytes' => [str_repeat('é', 201), str_repeat('é', 199) . '…'];
		yield 'broken UTF-8' => ["a\xC3", 'a?'];
	}

	#[DataProvider('values')]
	public function testKeepsShortSafeValues(mixed $given, mixed $kept): void {
		$this->assertSame(['x' => $kept], LoggedValues::pick(['x'], ['x' => $given, 'y' => 'not named']));
	}

	/** @return iterable<string, array{mixed}> */
	public static function unwanted(): iterable {
		yield 'null' => [null];
		yield 'fraction' => [1.5];
		yield 'object' => [['a' => 'b']];
		yield 'list of objects' => [[['a' => 'b']]];
		yield 'empty list' => [[]];
	}

	#[DataProvider('unwanted')]
	public function testLeavesOutOtherValues(mixed $given): void {
		$this->assertSame([], LoggedValues::pick(['x', 'missing'], ['x' => $given]));
	}
}
