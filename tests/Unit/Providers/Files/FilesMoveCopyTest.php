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
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\ForbiddenException;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Lock\LockedException;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * files_move and files_copy (files-provider spec, change add-files-move-copy).
 */
class FilesMoveCopyTest extends TestCase {
	private const HOME = '/alice/files';

	private Folder&MockObject $home;
	private IRootFolder&MockObject $root;
	private FilesToolProvider $provider;
	private ToolContext $context;
	/** @var array<string, Node> what the home folder holds, by path */
	private array $nodes = [];
	/** @var array<string, list<Node>> what a folder finds inside it by file id, by the folder's path */
	private array $inside = [];

	protected function setUp(): void {
		$this->home = $this->createMock(Folder::class);
		$this->home->method('getId')->willReturn(1);
		$this->home->method('isCreatable')->willReturn(true);
		$this->home->method('getFullPath')->willReturnCallback(static fn (string $p): string => self::HOME . '/' . $p);
		$this->home->method('getRelativePath')->willReturnCallback(static fn (string $p): string => substr($p, strlen(self::HOME)));
		$this->home->method('nodeExists')->willReturnCallback(fn (string $p): bool => isset($this->nodes[$p]));
		$this->home->method('get')->willReturnCallback(fn (string $p): Node => $this->nodes[$p] ?? throw new NotFoundException());
		$this->root = $this->createMock(IRootFolder::class);
		$this->root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new FilesToolProvider($this->root, $this->createMock(IUserManager::class), $this->createMock(IDateTimeZone::class), $this->createMock(\OCP\IPreview::class));
	}

	/**
	 * Adds a node to the home folder.
	 *
	 * @template T of Node
	 * @param class-string<T> $class
	 * @return T&MockObject
	 */
	private function add(string $class, string $path, int $id, ?bool $canDownload = null, bool $creatable = true): Node&MockObject {
		$node = $this->createMock($class);
		$node->method('isCreatable')->willReturn($creatable);
		$node->method('getId')->willReturn($id);
		$node->method('getPath')->willReturn(self::HOME . '/' . $path);
		$node->method('getStorage')->willReturn($this->storage($canDownload));
		if ($class === Folder::class) {
			$node->method('getById')->willReturnCallback(fn (): array => $this->inside[$path] ?? []);
		}
		return $this->nodes[$path] = $node;
	}

	/**
	 * A plain storage, or that of a share with download enabled or disabled. The share's content may
	 * always be seen, as with shareapi_allow_view_without_download on.
	 */
	private function storage(?bool $canDownload): IStorage {
		if ($canDownload === null) {
			$storage = $this->createMock(IStorage::class);
			$storage->method('instanceOfStorage')->willReturn(false);
			return $storage;
		}
		$share = $this->createMock(IShare::class);
		$share->method('canDownload')->willReturn($canDownload);
		$share->method('canSeeContent')->willReturn(true);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		return $storage;
	}

	private function mount(string $path, ?IStorage $storage): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getMountPoint')->willReturn(self::HOME . '/' . $path . '/');
		$mount->method('getStorage')->willReturn($storage);
		return $mount;
	}

	private function call(string $tool, string $from, string $to): ToolResult {
		return $this->provider->callTool($tool, ['from' => $from, 'to' => $to], $this->context);
	}

	private function assertRefused(string $message, ToolResult $result): void {
		$this->assertTrue($result->isError());
		$this->assertSame($message, $result->toArray()['content'][0]['text']);
	}

	private function assertUntouched(Node&MockObject $node): void {
		$node->expects($this->never())->method('move');
		$node->expects($this->never())->method('copy');
	}

	/** @return array<string, array{string}> */
	public static function tools(): array {
		return ['move' => ['move'], 'copy' => ['copy']];
	}

	#[DataProvider('tools')]
	public function testMovesOrCopiesToTheFullNewPath(string $tool): void {
		$this->add(Folder::class, 'Archive', 2);
		$file = $this->add(File::class, 'report.pdf', 3);
		$file->expects($this->once())->method($tool)->with(self::HOME . '/Archive/2026.pdf');
		$file->expects($this->never())->method($tool === 'move' ? 'copy' : 'move');

		$result = $this->call($tool, '/report.pdf', 'Archive//2026.pdf');

		$this->assertFalse($result->isError());
		$this->assertSame(['from' => '/report.pdf', 'to' => '/Archive/2026.pdf'], $result->toArray()['structuredContent']);
	}

	#[DataProvider('tools')]
	public function testRefusesAnExistingTarget(string $tool): void {
		$this->assertUntouched($this->add(File::class, 'a.md', 2));
		$this->add(File::class, 'b.md', 3);

		$this->assertRefused('Already exists: /b.md', $this->call($tool, 'a.md', 'b.md'));
		$this->assertRefused('Already exists: /a.md', $this->call($tool, 'a.md', 'a.md'));
	}

	#[DataProvider('tools')]
	public function testRefusesAMissingSource(string $tool): void {
		$this->assertRefused('Not found: /gone.md', $this->call($tool, 'gone.md', 'b.md'));
	}

	#[DataProvider('tools')]
	public function testRefusesAMissingParentOfTheTarget(string $tool): void {
		$this->assertUntouched($this->add(File::class, 'a.md', 2));

		$this->assertRefused('Parent folder not found: /missing', $this->call($tool, 'a.md', 'missing/a.md'));
		$this->assertRefused('Not a folder: /a.md', $this->call($tool, 'a.md', 'a.md/b.md'));
	}

	/** @return array<string, array{string, string, string, string}> */
	public static function wrongArguments(): array {
		return [
			'move the top folder' => ['move', '/', 'a', 'Refusing to move the top folder'],
			'copy the top folder' => ['copy', './', 'a', 'Refusing to copy the top folder'],
			'the top folder, with a backslash' => ['copy', '\\', 'a', 'Refusing to copy the top folder'],
			'no target name' => ['move', 'a', '/', 'to must name a file or folder'],
			'from leaves the home folder' => ['copy', '../bob/a', 'a', 'from must not contain ".."'],
			'to leaves the home folder' => ['move', 'a', '../bob/a', 'to must not contain ".."'],
			'to leaves it with backslashes' => ['move', 'a', '..\\bob\\a', 'to must not contain ".."'],
			'NUL byte' => ['copy', "a\0", 'b', 'from must not contain a NUL byte'],
		];
	}

	#[DataProvider('wrongArguments')]
	public function testRefusesWrongArguments(string $tool, string $from, string $to, string $message): void {
		$this->home->expects($this->never())->method('get');

		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage($message);
		$this->call($tool, $from, $to);
	}

	#[DataProvider('tools')]
	public function testRefusesAFolderIntoItself(string $tool): void {
		$folder = $this->add(Folder::class, 'Projects', 2);
		$this->assertUntouched($folder);
		$message = "Cannot $tool a folder into itself: /Projects";

		$this->assertRefused($message, $this->call($tool, 'Projects', 'Projects/new'));
		// Nextcloud reads a backslash as a slash.
		$this->assertRefused($message, $this->call($tool, 'Projects', 'Projects\\new'));
	}

	/**
	 * Two shares of one owner can overlap: a folder, and a folder inside it. Their paths do not
	 * nest, but a copy of the outer one into the inner one would never end.
	 */
	#[DataProvider('tools')]
	public function testRefusesAFolderIntoItselfThroughAnotherShare(string $tool): void {
		$outer = $this->add(Folder::class, 'Outer', 2, true);
		$this->add(Folder::class, 'Inner', 3, true);
		$insideOuter = $this->createMock(Folder::class);
		$this->inside['Outer'] = [$insideOuter];
		$outer->method('isSubNode')->with($insideOuter)->willReturn(true);
		$this->assertUntouched($outer);

		$this->assertRefused("Cannot $tool a folder into itself: /Outer", $this->call($tool, 'Outer', 'Inner/new'));
	}

	#[DataProvider('tools')]
	public function testASiblingWithTheSamePrefixIsNotTheFolderItself(string $tool): void {
		$folder = $this->add(Folder::class, 'Work', 2);
		$this->add(Folder::class, 'Work2', 3);
		$folder->expects($this->once())->method($tool)->with(self::HOME . '/Work2/Work');

		$this->assertFalse($this->call($tool, 'Work', 'Work2/Work')->isError());
	}

	#[DataProvider('tools')]
	public function testRefusesAFileInAShareWithDownloadDisabled(string $tool): void {
		$this->assertUntouched($this->add(File::class, 'Shared/secret.pdf', 2, false));

		$this->assertRefused('Not permitted: /Shared/secret.pdf', $this->call($tool, 'Shared/secret.pdf', 'secret.pdf'));
	}

	#[DataProvider('tools')]
	public function testRefusesASharedFolderWithDownloadDisabled(string $tool): void {
		$this->assertUntouched($this->add(Folder::class, 'Shared', 2, false));

		$this->assertRefused('Not permitted: /Shared', $this->call($tool, 'Shared', 'Mine'));
	}

	#[DataProvider('tools')]
	public function testRefusesAFolderThatHoldsAShareWithDownloadDisabled(string $tool): void {
		$this->assertUntouched($this->add(Folder::class, 'Own', 2));
		$this->root->method('getMountsIn')->with(self::HOME . '/Own')->willReturn([
			$this->mount('Own/a', null),
			$this->mount('Own/b', $this->storage(true)),
			$this->mount('Own/c/Secret', $this->storage(false)),
		]);

		$this->assertRefused('Not permitted: /Own/c/Secret', $this->call($tool, 'Own', 'Mine'));
	}

	#[DataProvider('tools')]
	public function testAllowsAShareWithDownloadEnabled(string $tool): void {
		$this->add(Folder::class, 'Shared', 2, true)->expects($this->once())->method($tool);

		$this->assertFalse($this->call($tool, 'Shared', 'Mine')->isError());
	}

	public function testMovesAFolderWithTheSharesInIt(): void {
		$this->root->method('getMountsIn')->willReturn([$this->mount('Own/b', $this->storage(true))]);
		$this->add(Folder::class, 'Own', 2)->expects($this->once())->method('move');

		$this->assertFalse($this->call('move', 'Own', 'Mine')->isError());
	}

	/**
	 * Nextcloud copies within one storage and leaves out what is mounted below, without an error.
	 */
	public function testRefusesToCopyAFolderWithAMountInIt(): void {
		$this->assertUntouched($this->add(Folder::class, 'Own', 2));
		$this->root->method('getMountsIn')->willReturn([$this->mount('Own/b', $this->storage(true))]);

		$this->assertRefused('Cannot copy a folder that holds a share or other storage: /Own/b', $this->call('copy', 'Own', 'Mine'));
	}

	/**
	 * Node::move() does not ask for create permission on the top folder of a received share.
	 */
	#[DataProvider('tools')]
	public function testRefusesATargetFolderTheUserMayNotCreateIn(string $tool): void {
		$this->add(Folder::class, 'ReadOnly', 2, true, creatable: false);
		$this->assertUntouched($this->add(File::class, 'a.md', 3));

		$this->assertRefused('Not permitted: /a.md to /ReadOnly/a.md', $this->call($tool, 'a.md', 'ReadOnly/a.md'));
	}

	/**
	 * A rename needs no create permission; Nextcloud decides it by update permission.
	 */
	public function testLeavesARenameInTheSameFolderToNextcloud(): void {
		$this->add(Folder::class, 'Shared', 2, true, creatable: false);
		$this->add(File::class, 'Shared/a.md', 3, true)->expects($this->once())->method('move');

		$this->assertFalse($this->call('move', 'Shared/a.md', 'Shared/b.md')->isError());
	}

	/**
	 * Node::copy() does not check the new name; Node::move() does.
	 */
	#[DataProvider('tools')]
	public function testRefusesANameNextcloudForbids(string $tool): void {
		$this->home->method('verifyPath')->with('a:b.md')->willThrowException(new InvalidPathException());
		$this->assertUntouched($this->add(File::class, 'a.md', 2));

		$this->assertRefused('Not permitted: /a.md to /a:b.md', $this->call($tool, 'a.md', 'a:b.md'));
	}

	public function testSaysWhenAFailedCopyLeftAPartBehind(): void {
		$folder = $this->add(Folder::class, 'Projects', 2);
		$folder->method('copy')->willReturnCallback(function (): never {
			$this->add(Folder::class, 'Projects 2', 3);
			throw new NotPermittedException();
		});

		$this->assertRefused('The copy failed and is incomplete: /Projects 2', $this->call('copy', 'Projects', 'Projects 2'));
	}

	/** @return array<string, array{string, \Exception}> */
	public static function refusals(): array {
		return [
			'move, not permitted' => ['move', new NotPermittedException()],
			'move, forbidden' => ['move', new ForbiddenException('Moving a share into another share is not allowed', false)],
			'copy, not permitted' => ['copy', new NotPermittedException()],
			'copy, forbidden' => ['copy', new ForbiddenException('No', false)],
			'move, invalid path' => ['move', new InvalidPathException()],
		];
	}

	#[DataProvider('refusals')]
	public function testNextcloudsRefusalIsAToolError(string $tool, \Exception $refusal): void {
		$this->add(File::class, 'a.md', 2)->method($tool)->willThrowException($refusal);

		$this->assertRefused('Not permitted: /a.md to /b.md', $this->call($tool, 'a.md', 'b.md'));
	}

	#[DataProvider('tools')]
	public function testAForbiddenTargetNameIsAToolError(string $tool): void {
		$home = $this->createMock(Folder::class);
		$home->method('get')->willReturn($this->createMock(File::class));
		// Nextcloud's local storage throws this for .htaccess.
		$home->method('nodeExists')->willThrowException(new ForbiddenException('Invalid path', false));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($home);
		$this->provider = new FilesToolProvider($root, $this->createMock(IUserManager::class), $this->createMock(IDateTimeZone::class), $this->createMock(\OCP\IPreview::class));

		$this->assertRefused('Not permitted: /a.md to /.htaccess', $this->call($tool, 'a.md', '.htaccess'));
	}

	#[DataProvider('tools')]
	public function testALockedFileIsAToolError(string $tool): void {
		$this->add(File::class, 'a.md', 2)->method($tool)->willThrowException(new LockedException('a.md'));

		$this->assertRefused('Locked, try again later: /a.md to /b.md', $this->call($tool, 'a.md', 'b.md'));
	}

	#[DataProvider('tools')]
	public function testASourceThatDisappearsIsNotFound(string $tool): void {
		$this->add(File::class, 'a.md', 2)->method($tool)->willThrowException(new NotFoundException());

		$this->assertRefused('Not found: /a.md', $this->call($tool, 'a.md', 'b.md'));
	}
}
