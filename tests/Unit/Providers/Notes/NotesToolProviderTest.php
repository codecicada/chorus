<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Notes;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Notes\NotesToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Notes\Service\Note;
use OCA\Notes\Service\NoteDoesNotExistException;
use OCA\Notes\Service\NoteNotWritableException;
use OCA\Notes\Service\NotesService;
use OCP\Files\File;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NotesToolProviderTest extends TestCase {
	private NotesService&MockObject $service;
	private NotesToolProvider $provider;
	private ToolContext $context;

	protected function setUp(): void {
		$this->service = $this->createMock(NotesService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new NotesToolProvider($this->service);
	}

	/**
	 * A storage for a mocked file: a plain one, or a share whose content the user can or cannot see.
	 */
	private function storage(?bool $canSeeContent = null): IStorage {
		if ($canSeeContent === null) {
			$storage = $this->createMock(IStorage::class);
			$storage->method('instanceOfStorage')->willReturn(false);
			return $storage;
		}
		$share = $this->createMock(IShare::class);
		$share->method('canSeeContent')->willReturn($canSeeContent);
		$share->method('canDownload')->willReturn(false);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		return $storage;
	}

	private function note(int $id, string $title, string $category = '', string $content = '', int $modified = 1764600000, bool $readOnly = false, int $size = 10, ?string $stored = null, ?bool $canSeeContent = null, string $internalPath = 'note.md'): Note&MockObject {
		$note = $this->createMock(Note::class);
		$note->method('getId')->willReturn($id);
		$note->method('getTitle')->willReturn($title);
		$note->method('getCategory')->willReturn($category);
		$note->method('getContent')->willReturn($content);
		$note->method('getModified')->willReturn($modified);
		$note->method('getFavorite')->willReturn(false);
		$note->method('getReadOnly')->willReturn($readOnly);
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn($size);
		$file->method('getStorage')->willReturn($this->storage($canSeeContent));
		$file->method('getInternalPath')->willReturn($internalPath);
		$file->method('fopen')->with('rb')->willReturnCallback(static fn () => self::stream($stored ?? $content));
		$note->method('getFile')->willReturn($file);
		return $note;
	}

	/** @return resource */
	private static function stream(string $content) {
		$handle = fopen('php://memory', 'r+b');
		fwrite($handle, $content);
		rewind($handle);
		return $handle;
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
	private function assertRefused(string $message, string $tool, array $arguments): void {
		try {
			$result = $this->call($tool, $arguments);
			$this->assertTrue($result['isError'] ?? false, 'expected a refusal');
			$this->assertSame($message, $result['content'][0]['text']);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	/** @return list<array{string, array<string, mixed>, ?string}> */
	public static function boundedWrites(): array {
		$long = static fn (int $n): string => str_repeat('a', $n);
		$cases = [];
		foreach (['create' => [], 'update' => ['id' => 1]] as $tool => $base) {
			$cases[] = [$tool, $base + ['title' => $long(255), 'category' => $long(255), 'content' => str_repeat('é', 1048576)], null];
			$cases[] = [$tool, $base + ['title' => $long(256)], 'title must be at most 255 characters long'];
			$cases[] = [$tool, $base + ['category' => $long(256)], 'category must be at most 255 characters long'];
			$cases[] = [$tool, $base + ['content' => $long(1048577)], 'content must be at most 1048576 characters long'];
		}
		return $cases;
	}

	/** @param array<string, mixed> $arguments */
	#[DataProvider('boundedWrites')]
	public function testWritesBoundTitleCategoryAndContent(string $name, array $arguments, ?string $violation): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->name === $name) {
				$this->assertSame($violation, $validator->validate($tool->inputSchema, $arguments));
				return;
			}
		}
		$this->fail('no tool ' . $name);
	}

	public function testPublishesFiveToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive];
		}
		$this->assertSame([
			'list' => [true, false],
			'read' => [true, false],
			'create' => [false, false],
			'update' => [false, true],
			'delete' => [false, true],
		], $hints);
	}

	public function testAWriteGrantAllowsReadingAndCreatingOnly(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list', 'read', 'create'], $allowed);
	}

	public function testListSearchesFiltersAndSortsNewestFirst(): void {
		$this->service->expects($this->once())->method('search')->with('alice', 'milk')->willReturn([
			$this->note(1, 'Old', 'Home', 'milk', 1000),
			$this->note(2, 'New', 'Home', 'milk', 2000),
			$this->note(3, 'Elsewhere', 'Work', 'milk', 3000),
		]);
		$this->service->expects($this->never())->method('getAll');
		$items = $this->call('list', ['query' => 'milk', 'category' => 'Home'])['structuredContent']['items'];
		$this->assertSame(['New', 'Old'], array_column($items, 'title'));
		$this->assertSame(['id', 'title', 'category', 'favorite', 'modified', 'readonly'], array_keys($items[0]));
		$this->assertSame(date(DATE_ATOM, 2000), $items[0]['modified']);
	}

	public function testListWithoutQueryAndALimit(): void {
		$this->service->expects($this->once())->method('getAll')->with('alice')->willReturn([
			'notes' => [5 => $this->note(5, 'A', modified: 1), 6 => $this->note(6, 'B', modified: 2)],
			'categories' => [], 'folders' => [],
		]);
		$this->assertSame([6], array_column($this->call('list', ['limit' => 1])['structuredContent']['items'], 'id'));
	}

	public function testReadANote(): void {
		$this->service->method('get')->with('alice', 7)->willReturn($this->note(7, 'Shopping', 'Home', 'milk'));
		$result = $this->call('read', ['id' => 7])['structuredContent'];
		$this->assertSame(['Shopping', 'Home', 'milk', false], [$result['title'], $result['category'], $result['content'], $result['readonly']]);
	}

	public function testReadRefusals(): void {
		$big = $this->note(8, 'Big', size: 2000000);
		$big->expects($this->never())->method('getContent');
		$big->getFile()->expects($this->never())->method('fopen');
		$this->service->method('get')->willReturnCallback(fn (string $uid, int $id): Note => match ($id) {
			8 => $big,
			default => throw new NoteDoesNotExistException(),
		});
		$this->assertRefused('Not found: note 999999', 'read', ['id' => 999999]);
		$this->assertRefused('The note has 2000000 bytes. This tool reads at most 1048576 bytes.', 'read', ['id' => 8]);
	}

	public function testANoteInAShareWhoseContentTheUserMayNotSeeIsRefused(): void {
		$note = $this->note(9, 'Secret', content: 'hidden', canSeeContent: false);
		$note->expects($this->never())->method('getContent');
		$note->expects($this->never())->method('setTitleCategory');
		$note->getFile()->expects($this->never())->method('fopen');
		$this->service->method('get')->with('alice', 9)->willReturn($note);
		$this->assertRefused('Not permitted: note 9', 'read', ['id' => 9]);
		$this->assertRefused('Not permitted: note 9', 'update', ['id' => 9, 'title' => 'Renamed']);
	}

	public function testANoteInAShareWhoseContentTheUserMaySeeIsRead(): void {
		$this->service->method('get')->with('alice', 9)->willReturn($this->note(9, 'Shared', content: 'visible', canSeeContent: true));
		$this->assertSame('visible', $this->call('read', ['id' => 9])['structuredContent']['content']);
	}

	public function testReadRefusesALargeNoteWhoseCachedSizeIsStale(): void {
		$big = $this->note(8, 'Big', size: 10, stored: str_repeat('a', NotesToolProvider::MAX_READ_BYTES + 5));
		$big->expects($this->never())->method('getContent');
		$this->service->method('get')->with('alice', 8)->willReturn($big);
		$this->assertRefused('The note has 1048581 bytes. This tool reads at most 1048576 bytes.', 'read', ['id' => 8]);
	}

	public function testReadsANoteOfExactlyTheLimit(): void {
		$content = str_repeat('a', NotesToolProvider::MAX_READ_BYTES);
		$this->service->method('get')->with('alice', 8)->willReturn($this->note(8, 'Full', content: $content, size: NotesToolProvider::MAX_READ_BYTES));
		$this->assertSame($content, $this->call('read', ['id' => 8])['structuredContent']['content']);
	}

	public function testCreateANote(): void {
		$note = $this->note(9, 'Shopping', 'Home', 'milk');
		$this->service->expects($this->once())->method('create')->with('alice', 'Shopping', 'Home')->willReturn($note);
		$note->expects($this->once())->method('setContent')->with('milk');
		$note->expects($this->once())->method('setFavorite')->with(true);
		$this->service->method('get')->with('alice', 9)->willReturn($note);
		$result = $this->call('create', ['title' => 'Shopping', 'content' => 'milk', 'category' => 'Home', 'favorite' => true])['structuredContent'];
		$this->assertSame([9, 'Shopping', 'milk'], [$result['id'], $result['title'], $result['content']]);
	}

	public function testCreateTakesTheTitleFromTheContent(): void {
		$note = $this->note(10, 'Plan for Monday', content: '# Plan for Monday');
		$this->service->method('getTitleFromContent')->with('# Plan for Monday')->willReturn('Plan for Monday');
		$this->service->expects($this->once())->method('create')->with('alice', 'Plan for Monday', '')->willReturn($note);
		$note->expects($this->never())->method('setFavorite');
		$this->service->method('get')->willReturn($note);
		$this->assertSame('Plan for Monday', $this->call('create', ['content' => '# Plan for Monday'])['structuredContent']['title']);
	}

	public function testCreateNeedsATitleOrContent(): void {
		$this->service->expects($this->never())->method('create');
		$this->assertRefused('Give a title or content', 'create', []);
		$this->assertRefused('Give a title or content', 'create', ['title' => '', 'content' => '']);
	}

	public function testUpdateChangesOnlyTheGivenFields(): void {
		$note = $this->note(7, 'Shopping', 'Home', 'milk, bread');
		$this->service->method('get')->with('alice', 7)->willReturn($note);
		$note->expects($this->once())->method('setContent')->with('milk, bread');
		$note->expects($this->never())->method('setTitleCategory');
		$note->expects($this->never())->method('setFavorite');
		$result = $this->call('update', ['id' => 7, 'content' => 'milk, bread'])['structuredContent'];
		$this->assertSame(['Shopping', 'Home', 'milk, bread'], [$result['title'], $result['category'], $result['content']]);
	}

	public function testUpdateMovesTitleAndCategoryTogether(): void {
		$note = $this->note(7, 'Shopping', 'Home');
		$this->service->method('get')->willReturn($note);
		$note->expects($this->once())->method('setTitleCategory')->with('Shopping', 'Errands');
		$this->call('update', ['id' => 7, 'category' => 'Errands']);
	}

	public function testUpdateRefusals(): void {
		$readOnly = $this->note(11, 'Shared', readOnly: true);
		$readOnly->expects($this->never())->method('setContent');
		$this->service->method('get')->willReturnCallback(fn (string $uid, int $id): Note => match ($id) {
			7 => $this->note(7, 'Shopping'),
			11 => $readOnly,
			default => throw new NoteDoesNotExistException(),
		});
		$this->assertRefused('Give at least one field to change', 'update', ['id' => 7]);
		$this->assertRefused('Note is read-only: 11', 'update', ['id' => 11, 'content' => 'x']);
		$this->assertRefused('Not found: note 404', 'update', ['id' => 404, 'content' => 'x']);
	}

	public function testUpdateMapsTheNotWritableException(): void {
		$note = $this->note(7, 'Shopping');
		$note->method('setContent')->willThrowException(new NoteNotWritableException());
		$this->service->method('get')->willReturn($note);
		$this->assertRefused('Note is read-only: 7', 'update', ['id' => 7, 'content' => 'x']);
	}

	public function testDeleteANote(): void {
		$this->service->method('get')->with('alice', 7)->willReturn($this->note(7, 'Shopping'));
		$this->service->expects($this->once())->method('delete')->with('alice', 7);
		$this->assertSame(['deleted' => 7], $this->call('delete', ['id' => 7])['structuredContent']);
	}

	public function testDeletesANoteThatIsTheShareItself(): void {
		$this->service->method('get')->willReturn($this->note(12, 'Shared', canSeeContent: false, internalPath: ''));
		$this->service->expects($this->once())->method('delete')->with('alice', 12);
		$this->assertSame(['deleted' => 12], $this->call('delete', ['id' => 12])['structuredContent']);
	}

	public function testDeleteRefusals(): void {
		$this->service->method('get')->willReturnCallback(fn (string $uid, int $id): Note => match ($id) {
			11 => $this->note(11, 'Shared', readOnly: true),
			12 => $this->note(12, 'Without download', canSeeContent: false),
			13 => $this->note(13, 'Without download, may be viewed', canSeeContent: true),
			default => throw new NoteDoesNotExistException(),
		});
		$this->service->expects($this->never())->method('delete');
		$this->assertRefused('Not permitted: note 12', 'delete', ['id' => 12]);
		$this->assertRefused('Not permitted: note 13', 'delete', ['id' => 13]);
		$this->assertRefused('Note is read-only: 11', 'delete', ['id' => 11]);
		$this->assertRefused('Not found: note 404', 'delete', ['id' => 404]);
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
			'list' => [false, ['items[].title', 'items[].category']],
			'read' => [false, ['title', 'category', 'content']],
			'update' => [false, ['title', 'category', 'content']],
		], $marks);
	}
}
