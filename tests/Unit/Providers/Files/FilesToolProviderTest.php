<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FilesToolProviderTest extends TestCase {
	private Folder&MockObject $home;
	private FilesToolProvider $provider;
	private ToolContext $context;

	protected function setUp(): void {
		$this->home = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new FilesToolProvider($root);
	}

	public function testPublishesFiveToolsWithHonestHints(): void {
		$tools = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$tools[$tool->name] = [$tool->readOnly, $tool->destructive];
		}

		$this->assertSame([
			'list' => [true, false],
			'read' => [true, false],
			'write' => [false, true],
			'create_folder' => [false, false],
			'delete' => [false, true],
		], $tools);
	}

	/** @return array<string, array{string}> */
	public static function escapingPaths(): array {
		return [
			'parent' => ['../bob/secret.txt'],
			'nested parent' => ['Documents/../../bob'],
			'absolute parent' => ['/..'],
		];
	}

	#[DataProvider('escapingPaths')]
	public function testRejectsPathsThatLeaveTheHomeFolder(string $path): void {
		$this->home->expects($this->never())->method('get');

		$this->expectException(InvalidToolArgumentException::class);
		$this->provider->callTool('read', ['path' => $path], $this->context);
	}

	public function testNormalizesSlashesAndDots(): void {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(2);
		$file->method('getContent')->willReturn('hi');
		$this->home->expects($this->once())->method('get')->with('Documents/a.md')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => '//Documents/./a.md/'], $this->context);

		$this->assertSame('hi', $result->toArray()['content'][0]['text']);
	}

	public function testReadRefusesLargeFiles(): void {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(FilesToolProvider::MAX_READ_BYTES + 1);
		$file->expects($this->never())->method('getContent');
		$this->home->method('get')->willReturn($file);

		$this->assertTrue($this->provider->callTool('read', ['path' => 'big.bin'], $this->context)->isError());
	}

	public function testReadRefusesBinaryContent(): void {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(2);
		$file->method('getContent')->willReturn("\xff\xfe");
		$this->home->method('get')->willReturn($file);

		$this->assertTrue($this->provider->callTool('read', ['path' => 'a.bin'], $this->context)->isError());
	}

	public function testWriteCreatesAMissingFile(): void {
		$this->home->method('nodeExists')->with('notes.md')->willReturn(false);
		$this->home->expects($this->once())->method('newFile')->with('notes.md', 'hello');

		$result = $this->provider->callTool('write', ['path' => 'notes.md', 'content' => 'hello'], $this->context)->toArray();

		$this->assertSame(['path' => '/notes.md', 'size' => 5, 'created' => true], $result['structuredContent']);
	}

	public function testWriteReplacesAnExistingFile(): void {
		$file = $this->createMock(File::class);
		$file->expects($this->once())->method('putContent')->with('new');
		$this->home->method('nodeExists')->willReturn(true);
		$this->home->method('get')->willReturn($file);
		$this->home->expects($this->never())->method('newFile');

		$result = $this->provider->callTool('write', ['path' => 'notes.md', 'content' => 'new'], $this->context)->toArray();

		$this->assertFalse($result['structuredContent']['created']);
	}

	public function testWriteNeedsStringContent(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->provider->callTool('write', ['path' => 'a.md', 'content' => ['x']], $this->context);
	}

	public function testDeleteRefusesTheTopFolder(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->provider->callTool('delete', ['path' => '/'], $this->context);
	}

	public function testNotFoundBecomesAToolError(): void {
		$this->home->method('get')->willThrowException(new NotFoundException());

		$result = $this->provider->callTool('delete', ['path' => 'gone.txt'], $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('Not found: /gone.txt', $result->toArray()['content'][0]['text']);
	}

	// Exact error texts (change fix-files-error-messages).

	public function testErrorTextForAFileTooLargeDoesNotNameTheTool(): void {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn(FilesToolProvider::MAX_READ_BYTES + 1);
		$file->expects($this->never())->method('getContent');
		$this->home->method('get')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => 'big.bin'], $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('The file has 1048577 bytes. This tool reads at most 1048576 bytes.', $result->toArray()['content'][0]['text']);
	}

	public function testErrorTextForAPathWithANulByte(): void {
		$this->home->expects($this->never())->method('get');

		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessageMatches('/^path must not contain a NUL byte$/');
		$this->provider->callTool('read', ['path' => "a\0b"], $this->context);
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function nonStringPaths(): array {
		return [
			'number' => [['path' => 3]],
			'missing' => [[]],
		];
	}

	/** @param array<string, mixed> $arguments */
	#[DataProvider('nonStringPaths')]
	public function testErrorTextForAPathThatIsNotAString(array $arguments): void {
		$this->home->expects($this->never())->method('get');

		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessageMatches('/^path must be a string$/');
		$this->provider->callTool('list', $arguments, $this->context);
	}
}
