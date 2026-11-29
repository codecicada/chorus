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
use OCP\Files\NotPermittedException;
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

	// Writes need an existing parent folder (files-provider spec).

	/** @return array<string, array{string, array<string, string>, string}> */
	public static function creatingTools(): array {
		return [
			'write' => ['write', ['content' => 'x'], 'newFile'],
			'create_folder' => ['create_folder', [], 'newFolder'],
		];
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateRefusesAMissingParentFolder(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('get')->with('missing')->willThrowException(new NotFoundException());
		$this->home->expects($this->never())->method($creator);

		$result = $this->provider->callTool($tool, ['path' => 'missing/a'] + $extra, $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('Parent folder not found: /missing', $result->toArray()['content'][0]['text']);
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateRefusesAParentThatIsAFile(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('get')->with('notes.md')->willReturn($this->createMock(File::class));
		$this->home->expects($this->never())->method($creator);

		$result = $this->provider->callTool($tool, ['path' => 'notes.md/a'] + $extra, $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('Not a folder: /notes.md', $result->toArray()['content'][0]['text']);
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateWorksInAnExistingNestedFolder(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->with('Documents/Notes/a')->willReturn(false);
		$this->home->method('get')->with('Documents/Notes')->willReturn($this->createMock(Folder::class));
		$this->home->expects($this->once())->method($creator)->with('Documents/Notes/a');

		$result = $this->provider->callTool($tool, ['path' => 'Documents/Notes/a'] + $extra, $this->context);

		$this->assertFalse($result->isError());
		$this->assertSame('/Documents/Notes/a', $result->toArray()['structuredContent']['path']);
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateNamesAFileHigherUp(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('get')->willReturnCallback(fn (string $p) => match ($p) {
			'notes.md' => $this->createMock(File::class),
			default => throw new NotFoundException(),
		});
		$this->home->expects($this->never())->method($creator);

		$result = $this->provider->callTool($tool, ['path' => 'notes.md/x/a'] + $extra, $this->context);

		$this->assertSame('Not a folder: /notes.md', $result->toArray()['content'][0]['text']);
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateKeepsTheNearestMissingParentInTheMessage(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('get')->willReturnCallback(fn (string $p) => match ($p) {
			'Documents' => $this->createMock(Folder::class),
			default => throw new NotFoundException(),
		});
		$this->home->expects($this->never())->method($creator);

		$result = $this->provider->callTool($tool, ['path' => 'Documents/x/y/a'] + $extra, $this->context);

		$this->assertSame('Parent folder not found: /Documents/x/y', $result->toArray()['content'][0]['text']);
	}

	/** @param array<string, string> $extra */
	#[DataProvider('creatingTools')]
	public function testCreateReportsAForbiddenParentAsNotPermitted(string $tool, array $extra, string $creator): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('get')->with('private')->willThrowException(new NotPermittedException());
		$this->home->expects($this->never())->method($creator);

		$result = $this->provider->callTool($tool, ['path' => 'private/a'] + $extra, $this->context);

		$this->assertSame('Not permitted: /private/a', $result->toArray()['content'][0]['text']);
	}
}
