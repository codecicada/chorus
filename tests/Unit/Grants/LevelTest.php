<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\ToolDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LevelTest extends TestCase {
	/**
	 * @return array<string, array{bool, bool, Level}>
	 */
	public static function hints(): array {
		return [
			'read-only tool' => [true, false, Level::Read],
			'readOnly overrides destructive' => [true, true, Level::Read],
			'destructive tool' => [false, true, Level::Delete],
			'non-destructive write tool' => [false, false, Level::Write],
		];
	}

	/**
	 * Requirement: Hints set the grant level, scenario "Tool without hints".
	 */
	public function testAToolWithoutHintsNeedsDelete(): void {
		$this->assertSame(Level::Delete, Level::forTool(new ToolDefinition('x', 'X', 'X.', ['type' => 'object'])));
	}

	#[DataProvider('hints')]
	public function testHintsSetTheLevel(bool $readOnly, bool $destructive, Level $expected): void {
		$tool = new ToolDefinition('x', 'X', 'X.', ['type' => 'object'], readOnly: $readOnly, destructive: $destructive);

		$this->assertSame($expected, Level::forTool($tool));
	}

	public function testLevelsAreOrdered(): void {
		$order = [Level::None, Level::Read, Level::Write, Level::Delete];
		foreach ($order as $i => $grant) {
			foreach ($order as $j => $required) {
				$this->assertSame($i >= $j, $grant->allows($required), $grant->value . ' allows ' . $required->value);
			}
		}
	}

	public function testParsesLevelNames(): void {
		$this->assertSame(Level::Write, Level::tryFrom('write'));
		$this->assertNull(Level::tryFrom('admin'));
	}

	/**
	 * spec: oauth, "Cap on a client": no stored value is no cap; an unknown one allows nothing.
	 */
	public function testReadsAStoredCap(): void {
		$this->assertNull(Level::storedCap(null));
		$this->assertSame(Level::Read, Level::storedCap('read'));
		$this->assertSame(Level::Delete, Level::storedCap('delete'));
		foreach (['', 'admin', 'Read', 'none'] as $value) {
			$this->assertSame(Level::None, Level::storedCap($value), $value);
		}
	}

	public function testOnlyReadWriteAndDeleteCanBeChosenAsACap(): void {
		foreach ([Level::Read, Level::Write, Level::Delete] as $level) {
			$this->assertSame($level, Level::chosenCap($level->value));
		}
		foreach ([null, '', 'none', 'admin', 'Read', ['read'], 1, true] as $value) {
			try {
				Level::chosenCap($value);
				$this->fail('accepted ' . json_encode($value));
			} catch (InvalidGrantInputException $e) {
				$this->assertSame('The level must be read, write or delete', $e->getMessage());
			}
		}
	}

	/**
	 * spec: grants, "Client caps narrow grants". Null is no cap, so it never wins over one.
	 */
	public function testTheLowestCapCounts(): void {
		$this->assertNull(Level::lowestCap());
		$this->assertNull(Level::lowestCap(null, null));
		$this->assertSame(Level::Write, Level::lowestCap(null, Level::Delete, Level::Write));
		$this->assertSame(Level::None, Level::lowestCap(Level::None, null, Level::Read));
	}
}
