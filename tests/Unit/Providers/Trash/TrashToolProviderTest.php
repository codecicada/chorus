<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Trash;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Trash\TrashToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Files_Trashbin\Trash\ITrashItem;
use OCA\Files_Trashbin\Trash\ITrashManager;
use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotPermittedException;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TrashToolProviderTest extends TestCase {
	private TrashToolProvider $provider;
	private ToolContext $context;
	/** @var array<int, ITrashItem> alice's trash by file id, newest deletion first, as Nextcloud returns it */
	private array $trashed = [];
	/** @var array<int, string> full path by file id, of the files a lookup by id finds */
	private array $files = [];
	/** @var list<int> ids Nextcloud was asked to restore */
	private array $restored = [];
	/** What Nextcloud does with a restore: a path the item lands at, an exception, or null for a silent failure. */
	private string|\Exception|null $outcome = null;
	/** Thrown after the item moved, as by a listener of Nextcloud's restore event. */
	private ?\Exception $afterMove = null;
	/** @var list<string> */
	private array $warnings = [];

	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($user);
		$trash = $this->createMock(ITrashManager::class);
		$trash->method('listTrashRoot')->with($user)->willReturnCallback(fn (): array => array_values($this->trashed));
		$trash->method('restoreItem')->willReturnCallback(function (ITrashItem $item): void {
			$id = (int)$item->getId();
			$this->restored[] = $id;
			if ($this->outcome instanceof \Exception) {
				throw $this->outcome;
			}
			if ($this->outcome !== null) {
				unset($this->trashed[$id]);
				$this->files[$id] = $this->outcome;
			}
			if ($this->afterMove !== null) {
				throw $this->afterMove;
			}
		});
		$home = $this->createMock(Folder::class);
		$home->method('getFirstNodeById')->willReturnCallback(function (int $id): ?File {
			if (!isset($this->files[$id])) {
				return null;
			}
			$file = $this->createMock(File::class);
			$file->method('getPath')->willReturn($this->files[$id]);
			return $file;
		});
		$home->method('getRelativePath')->willReturnCallback(
			static fn (string $path): ?string => str_starts_with($path, '/alice/files/') ? substr($path, strlen('/alice/files')) : null,
		);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($home);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		$this->context = new ToolContext($user);
		$this->provider = new TrashToolProvider($trash, $root, $users, $zone, $logger);
	}

	private function trash(int $id, string $name, string $location, int $deleted = 1700000000, string $type = FileInfo::TYPE_FILE): void {
		$item = $this->createMock(ITrashItem::class);
		$item->method('getId')->willReturn($id);
		$item->method('getName')->willReturn($name);
		$item->method('getType')->willReturn($type);
		$item->method('getSize')->willReturn(12);
		$item->method('getMimetype')->willReturn($type === FileInfo::TYPE_FOLDER ? 'httpd/unix-directory' : 'text/plain');
		$item->method('getOriginalLocation')->willReturn($location);
		$item->method('getDeletedTime')->willReturn($deleted);
		$this->trashed[$id] = $item;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function call(string $tool, array $arguments = []): array {
		return $this->provider->callTool($tool, $arguments, $this->context)->toArray();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertToolError(string $message, string $tool, array $arguments): void {
		$result = $this->call($tool, $arguments);
		$this->assertTrue($result['isError'] ?? false, 'expected a tool error');
		$this->assertSame($message, $result['content'][0]['text']);
	}

	public function testToolsHintsAndSchemas(): void {
		$tools = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull((new SchemaValidator())->check($tool->inputSchema), $tool->name);
			$tools[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent, $tool->openWorld, Level::forTool($tool), $tool->untrusted];
		}
		$this->assertSame([
			'list' => [true, false, false, false, Level::Read, ['items[].name', 'items[].originalPath']],
			'restore' => [false, false, false, false, Level::Write, ['path', 'originalPath']],
		], $tools);
	}

	public function testListsTheTrashWithDatesInTheUsersZone(): void {
		$this->trash(42, 'notes.md', 'Documents/notes.md');
		$this->trash(43, 'Old', 'Old', 1699990000, FileInfo::TYPE_FOLDER);
		$this->assertSame([
			['id' => 42, 'name' => 'notes.md', 'type' => 'file', 'size' => 12, 'mimetype' => 'text/plain', 'originalPath' => '/Documents/notes.md', 'deletedAt' => '2023-11-14T23:13:20+01:00'],
			['id' => 43, 'name' => 'Old', 'type' => 'folder', 'size' => 12, 'mimetype' => 'httpd/unix-directory', 'originalPath' => '/Old', 'deletedAt' => '2023-11-14T20:26:40+01:00'],
		], $this->call('list')['structuredContent']['items']);
	}

	public function testListsAnEmptyTrash(): void {
		$this->assertSame([], $this->call('list')['structuredContent']['items']);
	}

	public function testListStopsAtTheLimit(): void {
		for ($id = 1; $id <= 60; $id++) {
			$this->trash($id, "f$id.txt", "f$id.txt", 1700000000 - $id);
		}
		$ids = fn (array $arguments): array => array_column($this->call('list', $arguments)['structuredContent']['items'], 'id');
		$this->assertSame([1, 2], $ids(['limit' => 2]));
		$this->assertSame(range(1, 50), $ids([]));
	}

	public function testListFiltersByNameBeforeTheLimit(): void {
		$this->trash(1, 'photo.jpg', 'photo.jpg');
		$this->trash(2, 'Été 2026.md', 'Été 2026.md');
		$this->trash(3, 'été.md', 'été.md');
		$items = $this->call('list', ['name' => 'éTÉ', 'limit' => 1])['structuredContent']['items'];
		$this->assertSame([2], array_column($items, 'id'));
	}

	public function testRestoreReturnsWhereTheItemLanded(): void {
		$this->trash(42, 'notes.md', 'Documents/notes.md');
		$this->outcome = '/alice/files/Documents/notes.md';
		$this->assertSame(
			['id' => 42, 'path' => '/Documents/notes.md', 'originalPath' => '/Documents/notes.md'],
			$this->call('restore', ['id' => 42])['structuredContent'],
		);
		$this->assertSame([42], $this->restored);
	}

	public function testRestoreReportsAnotherNameAndFolder(): void {
		$this->trash(42, 'notes.md', 'Gone/notes.md');
		$this->outcome = '/alice/files/notes (restored).md';
		$this->assertSame(
			['id' => 42, 'path' => '/notes (restored).md', 'originalPath' => '/Gone/notes.md'],
			$this->call('restore', ['id' => 42])['structuredContent'],
		);
	}

	public function testRestoreTakesOnlyAnIdInTheUsersTrash(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		// A file of the user that is not in the trash.
		$this->files[7] = '/alice/files/kept.md';
		$this->assertToolError('Not found in the trash: 7', 'restore', ['id' => 7]);
		$this->assertSame([], $this->restored);
	}

	public function testRestoreRefusesATrashPath(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('id must be an integer');
		$this->call('restore', ['id' => '/notes.md.d1700000000']);
	}

	public function testASilentFailureIsAnError(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->assertToolError('Not restored: 42 is still in the trash', 'restore', ['id' => 42]);
	}

	public function testANodeStillInTheTrashIsNotARestore(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->files[42] = '/alice/files_trashbin/files/notes.md.d1700000000';
		$this->assertToolError('Not restored: 42 is still in the trash', 'restore', ['id' => 42]);
	}

	public function testAnItemThatLeftTheTrashButIsNotFoundIsAnError(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->outcome = '/elsewhere/notes.md';
		$this->assertToolError('42 left the trash, but was not found in the user\'s files', 'restore', ['id' => 42]);
	}

	public function testNextcloudsRefusals(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->outcome = new NotPermittedException('internal detail');
		$this->assertToolError('Not permitted: restore 42', 'restore', ['id' => 42]);
		$this->outcome = new NotEnoughSpaceException('internal detail');
		$this->assertToolError('Not enough free space to restore 42', 'restore', ['id' => 42]);
	}

	public function testAnErrorAfterTheMoveIsStillARestore(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->outcome = '/alice/files/notes.md';
		$this->afterMove = new \RuntimeException('a listener failed');
		$this->assertSame('/notes.md', $this->call('restore', ['id' => 42])['structuredContent']['path']);
		$this->assertSame(['Restored trash item 42, but Nextcloud reported an error afterwards'], $this->warnings);
	}

	public function testAnotherErrorGoesToTheRegistry(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->outcome = new \RuntimeException('boom');
		$this->expectExceptionObject($this->outcome);
		$this->call('restore', ['id' => 42]);
	}

	/**
	 * JSON has one number type: the schema check takes 42.0 for an integer.
	 */
	public function testRestoreTakesAWholeFloatId(): void {
		$this->trash(42, 'notes.md', 'notes.md');
		$this->outcome = '/alice/files/notes.md';
		$this->assertSame(42, $this->call('restore', ['id' => 42.0])['structuredContent']['id']);
	}

	public function testUnknownTool(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->call('empty');
	}
}
