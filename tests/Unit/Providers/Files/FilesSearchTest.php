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
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\Search\ISearchQuery;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FilesSearchTest extends TestCase {
	private Folder&MockObject $home;
	private IUser&MockObject $user;
	private FilesToolProvider $provider;
	private ToolContext $context;
	private ?ISearchQuery $query = null;
	private ?Folder $searched = null;
	/** @var list<Node> */
	private array $results = [];

	protected function setUp(): void {
		$this->home = $this->folder('');
		$this->home->method('getRelativePath')->willReturnCallback(static fn (string $path): ?string => str_starts_with($path, '/alice/files') ? substr($path, strlen('/alice/files')) : null);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($this->user);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(static fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? 'America/New_York' : 'UTC'));
		$this->context = new ToolContext($this->user);
		$this->provider = new FilesToolProvider($root, $users, $zone, $this->createMock(\OCP\IPreview::class));
	}

	private function folder(string $path): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files' . ($path === '' ? '' : '/' . $path));
		$folder->method('getName')->willReturn(basename($path));
		$folder->method('getMTime')->willReturn(1796000000);
		$folder->method('getSize')->willReturn(0);
		$folder->method('getMimetype')->willReturn('httpd/unix-directory');
		$folder->method('search')->willReturnCallback(function (ISearchQuery $query) use ($folder): array {
			$this->query = $query;
			$this->searched = $folder;
			return $this->results;
		});
		return $folder;
	}

	private function file(string $path, int $mtime, string $mime = 'application/pdf'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getPath')->willReturn('/alice/files/' . $path);
		$file->method('getName')->willReturn(basename($path));
		$file->method('getSize')->willReturn(1234);
		$file->method('getMimetype')->willReturn($mime);
		$file->method('getMTime')->willReturn($mtime);
		return $file;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function call(array $arguments): array {
		return $this->provider->callTool('search', $arguments, $this->context)->toArray();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertRefused(string $message, array $arguments): void {
		try {
			$result = $this->call($arguments);
			$this->assertTrue($result['isError'] ?? false, 'expected a refusal');
			$this->assertSame($message, $result['content'][0]['text']);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	public function testOneQueryWithEveryGivenCriterionNewestFirst(): void {
		$this->call(['name' => 'Report', 'mimetype' => 'application/pdf', 'modifiedAfter' => '2026-11-01', 'modifiedBefore' => '2026-12-01T12:00:00Z', 'tag' => 'Invoice', 'limit' => 10]);
		$this->assertSame($this->home, $this->searched);
		$this->assertSame(
			'(name like "%Report%" and mimetype eq "application\/pdf" and mtime gte 1793505600 and mtime lt 1796126400 and systemtag eq "Invoice")',
			(string)$this->query->getSearchOperation(),
		);
		$this->assertSame([10, 0, $this->user, false], [$this->query->getLimit(), $this->query->getOffset(), $this->query->getUser(), $this->query->limitToHome()]);
		$order = $this->query->getOrder();
		$this->assertCount(1, $order);
		$this->assertSame(['mtime', 'desc'], [$order[0]->getField(), $order[0]->getDirection()]);
	}

	public function testOneCriterionIsTheWholeOperation(): void {
		$this->call(['mimetype' => 'image']);
		$this->assertSame('mimetype like "image\/%"', (string)$this->query->getSearchOperation());
		$this->assertSame(50, $this->query->getLimit());
	}

	public function testWildcardsInTheNameMatchThemselves(): void {
		$this->call(['name' => '100%_done\\']);
		$this->assertSame('name like "%100\\\\%\\\\_done\\\\\\\\%"', (string)$this->query->getSearchOperation());
	}

	public function testResultsInTheUsersZoneWithRelativePaths(): void {
		$this->results = [$this->file('Work/Report 2026.pdf', 1796140800), $this->folder('Work/Reports')];
		$items = $this->call(['name' => 'report'])['structuredContent']['items'];
		$this->assertSame(['path' => 'Work/Report 2026.pdf', 'name' => 'Report 2026.pdf', 'type' => 'file', 'size' => 1234, 'mimetype' => 'application/pdf', 'modified' => '2026-12-01T11:00:00-05:00'], $items[0]);
		$this->assertSame(['Work/Reports', 'folder'], [$items[1]['path'], $items[1]['type']]);
	}

	public function testSearchInAFolder(): void {
		$work = $this->folder('Work');
		$this->home->method('get')->willReturnCallback(fn (string $path): Node => match ($path) {
			'Work' => $work,
			'notes.md' => $this->file('notes.md', 0, 'text/markdown'),
			default => throw new NotFoundException($path),
		});
		$this->call(['path' => '/Work/', 'name' => 'x']);
		$this->assertSame($work, $this->searched);
		$this->assertRefused('Not found: /Nope', ['path' => 'Nope', 'name' => 'x']);
		$this->assertRefused('Not a folder: /notes.md', ['path' => 'notes.md', 'name' => 'x']);
	}

	public function testRefusals(): void {
		$this->assertRefused('Give at least one of name, mimetype, modifiedAfter, modifiedBefore or tag', ['path' => '/']);
		$this->assertRefused('Give at least one of name, mimetype, modifiedAfter, modifiedBefore or tag', ['name' => '']);
		$this->assertRefused('modifiedAfter must be an ISO 8601 date or date-time', ['modifiedAfter' => 'yesterday']);
		$this->assertRefused('mimetype must be a type such as application/pdf, or a group such as image', ['mimetype' => 'image/%']);
		$this->assertRefused('limit must be an integer from 1 to 200', ['name' => 'x', 'limit' => 0]);
		$this->assertNull($this->query);
	}
}
