<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Provider;

use OCA\Chorus\Provider\ToolResult;
use PHPUnit\Framework\TestCase;

class ToolResultTest extends TestCase {
	public function testTextResult(): void {
		$this->assertSame(['content' => [['type' => 'text', 'text' => 'hello']]], ToolResult::text('hello')->toArray());
	}

	public function testDataResultHasStructuredContentAndJsonText(): void {
		$result = ToolResult::data(['path' => '/a', 'size' => 3])->toArray();

		$this->assertSame(['path' => '/a', 'size' => 3], $result['structuredContent']);
		$this->assertSame('{"path":"/a","size":3}', $result['content'][0]['text']);
		$this->assertArrayNotHasKey('isError', $result);
	}

	public function testListDataIsWrappedInAnObject(): void {
		$result = ToolResult::data([1, 2])->toArray();

		$this->assertSame(['items' => [1, 2]], $result['structuredContent']);
	}

	public function testEmptyDataEncodesAsAnObject(): void {
		$result = ToolResult::data([])->toArray();

		$this->assertSame('{}', json_encode($result['structuredContent']));
		$this->assertSame('{}', $result['content'][0]['text']);
	}

	public function testListResultIsWrappedInAnObject(): void {
		$result = ToolResult::list([1, 2])->toArray();

		$this->assertSame(['items' => [1, 2]], $result['structuredContent']);
		$this->assertSame('{"items":[1,2]}', $result['content'][0]['text']);
		$this->assertArrayNotHasKey('isError', $result);
	}

	public function testEmptyListEncodesItemsAsAnArray(): void {
		$result = ToolResult::list([])->toArray();

		$this->assertSame('{"items":[]}', json_encode($result['structuredContent']));
		$this->assertSame('{"items":[]}', $result['content'][0]['text']);
	}

	public function testListDropsKeys(): void {
		$result = ToolResult::list(['a' => 1, 'b' => 2])->toArray();

		$this->assertSame(['items' => [1, 2]], $result['structuredContent']);
		$this->assertSame('{"items":[1,2]}', $result['content'][0]['text']);
	}

	public function testErrorResult(): void {
		$result = ToolResult::error('Not found: /x');

		$this->assertTrue($result->isError());
		$this->assertSame(['content' => [['type' => 'text', 'text' => 'Not found: /x']], 'isError' => true], $result->toArray());
	}
}
