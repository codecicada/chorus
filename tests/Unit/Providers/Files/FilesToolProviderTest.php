<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use OCP\Share\IShare;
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
		$this->provider = new FilesToolProvider($root, $this->createMock(\OCP\IUserManager::class), $this->createMock(\OCP\IDateTimeZone::class), $this->createMock(\OCP\IPreview::class));
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testWriteContentIsAtMost1048576Characters(): void {
		$validator = new SchemaValidator();
		$write = null;
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->name === 'write') {
				$write = $tool;
			}
		}
		$this->assertNotNull($write);

		$this->assertNull($validator->validate($write->inputSchema, ['path' => 'big.txt', 'content' => str_repeat('é', 1048576)]));
		$this->assertSame(
			'content must be at most 1048576 characters long',
			$validator->validate($write->inputSchema, ['path' => 'big.txt', 'content' => str_repeat('a', 1048577)]),
		);
	}

	public function testPublishesTheFileToolsAndSearchWithHonestHints(): void {
		$tools = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$tools[$tool->name] = [$tool->readOnly, $tool->destructive];
		}

		$this->assertSame([
			'list' => [true, false],
			'read' => [true, false],
			'read_document' => [true, false],
			'view_image' => [true, false],
			'write' => [false, true],
			'create_folder' => [false, false],
			'delete' => [false, true],
			'move' => [false, true],
			'copy' => [false, true],
			'search' => [true, false],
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
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(2);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream('hi'));
		$this->home->expects($this->once())->method('get')->with('Documents/a.md')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => '//Documents/./a.md/'], $this->context);

		$this->assertSame('hi', $result->toArray()['content'][0]['text']);
	}

	public function testReadRefusesAShareWhoseContentTheUserMayNotSee(): void {
		$file = $this->fileMock(canSeeContent: false);
		$file->method('getSize')->willReturn(2);
		$file->expects($this->never())->method('fopen');
		$this->home->method('get')->with('Shared/secret.md')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => 'Shared/secret.md'], $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('Not permitted: /Shared/secret.md', $result->toArray()['content'][0]['text']);
	}

	public function testReadsAShareWhoseContentTheUserMaySee(): void {
		$file = $this->fileMock(canSeeContent: true);
		$file->method('getSize')->willReturn(2);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream('hi'));
		$this->home->method('get')->willReturn($file);

		$this->assertSame('hi', $this->provider->callTool('read', ['path' => 'Shared/a.md'], $this->context)->toArray()['content'][0]['text']);
	}

	public function testReadRefusesLargeFiles(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(FilesToolProvider::MAX_READ_BYTES + 1);
		$file->expects($this->never())->method('fopen');
		$this->home->method('get')->willReturn($file);

		$this->assertTrue($this->provider->callTool('read', ['path' => 'big.bin'], $this->context)->isError());
	}

	public function testReadRefusesBinaryContent(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(2);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream("\xff\xfe"));
		$this->home->method('get')->willReturn($file);

		$this->assertTrue($this->provider->callTool('read', ['path' => 'a.bin'], $this->context)->isError());
	}

	private function fileMock(?bool $canSeeContent = null, bool $canDownload = false, string $internalPath = 'a.md'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($this->storage($canSeeContent, $canDownload));
		$file->method('getInternalPath')->willReturn($internalPath);
		return $file;
	}

	/**
	 * Requirement: Items in a share without download are not deleted.
	 */
	#[DataProvider('viewingAllowed')]
	public function testDeleteRefusesAnItemInsideAShareWithoutDownload(bool $canSeeContent): void {
		$file = $this->fileMock($canSeeContent, canDownload: false, internalPath: 'plan.md');
		$file->expects($this->never())->method('delete');
		$this->home->method('get')->with('Shared/plan.md')->willReturn($file);

		$this->assertSame('Not permitted: /Shared/plan.md', $this->errorText($this->provider->callTool('delete', ['path' => 'Shared/plan.md'], $this->context)));
	}

	/** @return array<string, array{bool}> */
	public static function viewingAllowed(): array {
		return ['viewing without download off' => [false], 'viewing without download on' => [true]];
	}

	#[DataProvider('deletable')]
	public function testDeletesTheShareItselfAndItemsInOtherStorage(?bool $canSeeContent, bool $canDownload, string $internalPath): void {
		$file = $this->fileMock($canSeeContent, $canDownload, $internalPath);
		$file->expects($this->once())->method('delete');
		$this->home->method('get')->willReturn($file);

		$this->assertSame(['deleted' => '/x'], $this->provider->callTool('delete', ['path' => 'x'], $this->context)->toArray()['structuredContent']);
	}

	/** @return array<string, array{?bool, bool, string}> */
	public static function deletable(): array {
		return [
			'the share itself' => [false, false, ''],
			'an item in a share with download' => [true, true, 'old.md'],
			"the user's own file" => [null, false, 'files/x'],
		];
	}

	/**
	 * A storage for a mocked file: a plain one, or a share whose content the user can or cannot see.
	 */
	private function storage(?bool $canSeeContent = null, bool $canDownload = false): IStorage {
		if ($canSeeContent === null) {
			$storage = $this->createMock(IStorage::class);
			$storage->method('instanceOfStorage')->willReturn(false);
			return $storage;
		}
		$share = $this->createMock(IShare::class);
		$share->method('canSeeContent')->willReturn($canSeeContent);
		$share->method('canDownload')->willReturn($canDownload);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		return $storage;
	}

	/** @return resource */
	private static function stream(string $content) {
		$handle = fopen('php://memory', 'r+b');
		fwrite($handle, $content);
		rewind($handle);
		return $handle;
	}

	public function testReadRefusesALargeFileWhoseCachedSizeIsStale(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(2);
		$file->expects($this->never())->method('getContent');
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream(str_repeat('a', FilesToolProvider::MAX_READ_BYTES + 5)));
		$this->home->method('get')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => 'big.txt'], $this->context);

		$this->assertTrue($result->isError());
		$this->assertSame('The file has 1048581 bytes. This tool reads at most 1048576 bytes.', $result->toArray()['content'][0]['text']);
	}

	public function testReadStopsAtTheLimitWhenTheStreamReportsNoSize(): void {
		UnsizedStream::register();
		UnsizedStream::$served = 0;
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(2);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => fopen('chorus-unsized://' . (FilesToolProvider::MAX_READ_BYTES + 70000), 'rb'));
		$this->home->method('get')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => 'big.txt'], $this->context);

		$this->assertSame('The file has 1048577 bytes. This tool reads at most 1048576 bytes.', $result->toArray()['content'][0]['text']);
		$this->assertLessThan(FilesToolProvider::MAX_READ_BYTES + 65536, UnsizedStream::$served);
	}

	public function testReadsAFileOfExactlyTheLimit(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(FilesToolProvider::MAX_READ_BYTES);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream(str_repeat('a', FilesToolProvider::MAX_READ_BYTES)));
		$this->home->method('get')->willReturn($file);

		$result = $this->provider->callTool('read', ['path' => 'max.txt'], $this->context);

		$this->assertFalse($result->isError());
		$this->assertSame(FilesToolProvider::MAX_READ_BYTES, strlen($result->toArray()['content'][0]['text']));
	}

	public function testWriteCreatesAMissingFile(): void {
		$this->home->method('nodeExists')->with('notes.md')->willReturn(false);
		$this->home->expects($this->once())->method('newFile')->with('notes.md', 'hello');

		$result = $this->provider->callTool('write', ['path' => 'notes.md', 'content' => 'hello'], $this->context)->toArray();

		$this->assertSame(['path' => '/notes.md', 'size' => 5, 'created' => true], $result['structuredContent']);
	}

	public function testWriteReplacesAnExistingFile(): void {
		$file = $this->fileMock();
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
		$this->home->method('get')->with('notes.md')->willReturn($this->fileMock());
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
			'notes.md' => $this->fileMock(),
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

	// Exact error texts (change fix-files-error-messages).

	public function testErrorTextForAFileTooLargeDoesNotNameTheTool(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(FilesToolProvider::MAX_READ_BYTES + 1);
		$file->expects($this->never())->method('fopen');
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

	// Specified in openspec/specs/files-provider/spec.md, previously untested.

	private function errorText(ToolResult $result): string {
		$this->assertTrue($result->isError());
		return $result->toArray()['content'][0]['text'];
	}

	/**
	 * Requirement: files_list, scenario "List a folder".
	 */
	public function testListReturnsThePathAndTheItems(): void {
		$file = $this->fileMock();
		$file->method('getName')->willReturn('a.md');
		$file->method('getSize')->willReturn(12);
		$file->method('getMimetype')->willReturn('text/markdown');
		$file->method('getMTime')->willReturn(1767225600);
		$sub = $this->createMock(Folder::class);
		$sub->method('getName')->willReturn('Old');
		$sub->method('getSize')->willReturn(0);
		$sub->method('getMimetype')->willReturn('httpd/unix-directory');
		$sub->method('getMTime')->willReturn(1767225600);
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$file, $sub]);
		$this->home->method('get')->with('Documents')->willReturn($folder);

		$result = $this->provider->callTool('list', ['path' => 'Documents'], $this->context)->toArray();

		$this->assertArrayNotHasKey('isError', $result);
		$this->assertSame([
			'path' => '/Documents',
			'items' => [
				['name' => 'a.md', 'type' => 'file', 'size' => 12, 'mimetype' => 'text/markdown', 'modified' => date(DATE_ATOM, 1767225600)],
				['name' => 'Old', 'type' => 'folder', 'size' => 0, 'mimetype' => 'httpd/unix-directory', 'modified' => date(DATE_ATOM, 1767225600)],
			],
		], $result['structuredContent']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $result['structuredContent']['items'][0]['modified']);
	}

	/**
	 * Requirement: files_list, for the top folder.
	 */
	public function testListOfTheTopFolderListsTheHomeFolder(): void {
		$this->home->expects($this->never())->method('get');
		$this->home->method('getDirectoryListing')->willReturn([]);

		$result = $this->provider->callTool('list', ['path' => '/'], $this->context)->toArray();

		$this->assertArrayNotHasKey('isError', $result);
		$this->assertSame('/', $result['structuredContent']['path']);
	}

	/**
	 * Requirement: files_list, scenario "List a file".
	 */
	public function testListOfAFileIsNotAFolder(): void {
		$this->home->method('get')->with('a.md')->willReturn($this->fileMock());

		$this->assertSame('Not a folder: /a.md', $this->errorText($this->provider->callTool('list', ['path' => 'a.md'], $this->context)));
	}

	/**
	 * Requirement: files_create_folder, scenario "Create a folder".
	 */
	public function testCreateFolder(): void {
		$this->home->method('nodeExists')->with('Projects')->willReturn(false);
		$this->home->expects($this->once())->method('newFolder')->with('Projects');

		$result = $this->provider->callTool('create_folder', ['path' => 'Projects'], $this->context)->toArray();

		$this->assertArrayNotHasKey('isError', $result);
		$this->assertSame(['path' => '/Projects'], $result['structuredContent']);
	}

	/**
	 * Requirement: files_create_folder, scenario "Folder exists".
	 */
	public function testCreateFolderThatExists(): void {
		$this->home->method('nodeExists')->with('Projects')->willReturn(true);
		$this->home->expects($this->never())->method('newFolder');

		$this->assertSame('Already exists: /Projects', $this->errorText($this->provider->callTool('create_folder', ['path' => 'Projects'], $this->context)));
	}

	/**
	 * Requirement: files_create_folder, for the top folder.
	 */
	public function testCreateFolderRefusesTheTopFolder(): void {
		$this->home->expects($this->never())->method('newFolder');

		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('path must name a folder');
		$this->provider->callTool('create_folder', ['path' => '/'], $this->context);
	}

	/**
	 * Requirement: Missing and forbidden paths are tool errors.
	 */
	public function testNotPermittedBecomesAToolError(): void {
		$file = $this->fileMock();
		$file->method('delete')->willThrowException(new NotPermittedException());
		$this->home->method('get')->with('Shared/locked.txt')->willReturn($file);

		$this->assertSame('Not permitted: /Shared/locked.txt', $this->errorText($this->provider->callTool('delete', ['path' => 'Shared/locked.txt'], $this->context)));
	}

	/**
	 * Requirement: Missing and forbidden paths are tool errors, when a folder cannot be created.
	 */
	public function testNotPermittedToCreateAFolderBecomesAToolError(): void {
		$this->home->method('nodeExists')->willReturn(false);
		$this->home->method('newFolder')->willThrowException(new NotPermittedException());

		$this->assertSame('Not permitted: /Projects', $this->errorText($this->provider->callTool('create_folder', ['path' => 'Projects'], $this->context)));
	}

	/**
	 * Requirement: files_read reads UTF-8 text of at most 1 MiB, scenario "Binary content".
	 */
	public function testBinaryContentErrorText(): void {
		$file = $this->fileMock();
		$file->method('getSize')->willReturn(2);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream("\xff\xfe"));
		$this->home->method('get')->with('a.bin')->willReturn($file);

		$this->assertSame('Not a UTF-8 text file: /a.bin', $this->errorText($this->provider->callTool('read', ['path' => 'a.bin'], $this->context)));
	}

	/**
	 * Requirements: Bundled tools mark text by other people, and Open-world hints of bundled tools (security-model).
	 */
	public function testMarksUntrustedFieldsAndOpenWorldTools(): void {
		$marks = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->openWorld || $tool->untrusted !== []) {
				$marks[$tool->name] = [$tool->openWorld, $tool->untrusted];
			}
		}
		$this->assertSame([
			'list' => [false, ['items[].name']],
			'read' => [false, ['*']],
			'read_document' => [false, ['*']],
			'view_image' => [false, ['*']],
			'search' => [false, ['items[].name', 'items[].path']],
		], $marks);
	}
}
