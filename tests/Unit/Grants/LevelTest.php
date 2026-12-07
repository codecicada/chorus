<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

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
}
