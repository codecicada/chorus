<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Provider;

use OCA\Chorus\Provider\ToolResult;
use PHPUnit\Framework\Attributes\DataProvider;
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

	public function testImageResultIsOneBase64ImageBlock(): void {
		$result = ToolResult::image("\x89PNG\xff", 'image/png');

		$this->assertFalse($result->isError());
		$this->assertSame(['content' => [['type' => 'image', 'data' => 'iVBORw==', 'mimeType' => 'image/png']]], ToolResult::image("\x89PNG", 'image/png')->toArray());
		$this->assertSame("\x89PNG\xff", base64_decode($result->toArray()['content'][0]['data'], true));
	}

	public function testANoticeFollowsTheImage(): void {
		$this->assertSame([
			['type' => 'image', 'data' => 'R0lG', 'mimeType' => 'image/gif'],
			['type' => 'text', 'text' => 'Careful'],
		], ToolResult::image('GIF', 'image/gif')->withNotice('Careful')->toArray()['content']);
	}

	public function testACaptionFollowsTheImageAndTheNoticeTheCaption(): void {
		$this->assertSame([
			['type' => 'image', 'data' => 'R0lG', 'mimeType' => 'image/gif'],
			['type' => 'text', 'text' => 'Page 1'],
			['type' => 'text', 'text' => 'Careful'],
		], ToolResult::image('GIF', 'image/gif', 'Page 1')->withNotice('Careful')->toArray()['content']);
	}

	/** @return array<string, array{string, string}> */
	public static function wrongImages(): array {
		return [
			'a type clients cannot show' => ['x', 'image/svg+xml'],
			'not an image type' => ['x', 'text/plain'],
			'no bytes' => ['', 'image/png'],
		];
	}

	#[DataProvider('wrongImages')]
	public function testImageRefusesAWrongTypeOrNoBytes(string $data, string $mimeType): void {
		$this->expectException(\InvalidArgumentException::class);
		ToolResult::image($data, $mimeType);
	}
}
