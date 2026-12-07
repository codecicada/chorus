<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Whiteboard;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Whiteboard\WhiteboardToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\Security\ISecureRandom;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WhiteboardToolProviderTest extends TestCase {
	private const NOW = 1796200000;
	private const MIME = 'application/vnd.excalidraw+json';

	private Folder&MockObject $home;
	private WhiteboardToolProvider $provider;
	private ToolContext $context;
	/** @var array<string, File&MockObject> files by normalized path */
	private array $files = [];
	/** @var array<string, string> last content written, by path */
	private array $written = [];
	private int $ids = 0;

	protected function setUp(): void {
		$this->home = $this->createMock(Folder::class);
		$this->home->method('nodeExists')->willReturnCallback(fn (string $path): bool => isset($this->files[$path]) || $path === 'Plans');
		$this->home->method('get')->willReturnCallback(function (string $path) {
			if ($path === 'Plans') {
				return $this->createMock(Folder::class);
			}
			return $this->files[$path] ?? throw new NotFoundException($path);
		});
		$this->home->method('newFile')->willReturnCallback(function (string $path, string $content): File {
			$this->written[$path] = $content;
			return $this->file($path, $content, 'new-etag', self::NOW);
		});
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(fn (): string => 'gen' . (++$this->ids));
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new \DateTimeZone('UTC'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new WhiteboardToolProvider($root, $time, $random, $zone);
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
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		return $storage;
	}

	private function file(string $path, string $content, string $etag = 'e1', int $mtime = self::NOW - 3600, ?int $cachedSize = null, ?bool $canSeeContent = null): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($this->storage($canSeeContent));
		$file->method('fopen')->with('rb')->willReturnCallback(static function () use ($content) {
			$stream = fopen('php://memory', 'r+b');
			fwrite($stream, $content);
			rewind($stream);
			return $stream;
		});
		$file->method('getEtag')->willReturn($etag);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getSize')->willReturn($cachedSize ?? strlen($content));
		$file->method('getMimetype')->willReturn(self::MIME);
		$file->method('getPath')->willReturn('/alice/files/' . $path);
		$file->method('putContent')->willReturnCallback(function (string $data) use ($path): void {
			$this->written[$path] = $data;
		});
		$this->files[$path] = $file;
		return $file;
	}

	/**
	 * A board as Whiteboard 2.1.2 saves it: a labelled rectangle, an ellipse, a bound arrow, a
	 * deleted element, an image, and keys the provider does not know.
	 */
	private function board(): string {
		return json_encode([
			'elements' => [
				['id' => 'box', 'type' => 'rectangle', 'x' => 10, 'y' => 20, 'width' => 160, 'height' => 80, 'version' => 3, 'versionNonce' => 7, 'boundElements' => [['type' => 'text', 'id' => 'lbl'], ['type' => 'arrow', 'id' => 'arr']], 'customData' => ['creator' => 'bob'], 'seed' => 1],
				['id' => 'lbl', 'type' => 'text', 'x' => 40, 'y' => 47, 'width' => 48, 'height' => 25, 'text' => 'Idea', 'containerId' => 'box', 'version' => 2],
				['id' => 'oval', 'type' => 'ellipse', 'x' => 300, 'y' => 20, 'width' => 100, 'height' => 100, 'version' => 2, 'boundElements' => [['type' => 'arrow', 'id' => 'arr']]],
				['id' => 'arr', 'type' => 'arrow', 'x' => 90, 'y' => 60, 'width' => 260, 'height' => 10, 'points' => [[0, 0], [260, 10]], 'startBinding' => ['elementId' => 'box', 'focus' => 0, 'gap' => 1], 'endBinding' => ['elementId' => 'oval', 'focus' => 0, 'gap' => 1], 'version' => 2],
				['id' => 'gone', 'type' => 'rectangle', 'x' => 0, 'y' => 0, 'width' => 1, 'height' => 1, 'isDeleted' => true],
				['id' => 'pic', 'type' => 'image', 'x' => 500, 'y' => 0, 'width' => 64, 'height' => 64, 'fileId' => 'f1'],
				['id' => 'note', 'type' => 'text', 'x' => 0, 'y' => 200, 'width' => 120, 'height' => 25, 'text' => 'Remember'],
			],
			'files' => ['f1' => ['dataURL' => 'data:image/png;base64,AAAA']],
			'appState' => new \stdClass(),
			'scrollToContent' => true,
			'futureKey' => ['kept' => true],
		], JSON_THROW_ON_ERROR);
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

	/**
	 * @return array<string, mixed>
	 */
	private function writtenBoard(string $path): array {
		return json_decode($this->written[$path], true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * @param array<string, mixed> $board
	 * @return array<string, array<string, mixed>>
	 */
	private static function byId(array $board): array {
		return array_column($board['elements'], null, 'id');
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testElementTextIsAtMost4096Characters(): void {
		$validator = new SchemaValidator();
		$tools = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$tools[$tool->name] = $tool;
		}
		$text = static fn (int $n): array => [['type' => 'text', 'x' => 0, 'y' => 0, 'text' => str_repeat('a', $n)]];

		foreach (['create' => ['path' => 'a.whiteboard'], 'add_elements' => ['path' => 'a.whiteboard', 'etag' => 'e']] as $name => $base) {
			$this->assertNull($validator->validate($tools[$name]->inputSchema, $base + ['elements' => $text(4096)]), $name);
			$this->assertSame(
				'elements[0].text must be at most 4096 characters long',
				$validator->validate($tools[$name]->inputSchema, $base + ['elements' => $text(4097)]),
				$name,
			);
		}
	}

	public static function elementIdFields(): array {
		return [
			'id' => ['id', static fn (string $v): array => ['type' => 'rectangle', 'id' => $v, 'x' => 0, 'y' => 0]],
			'from' => ['from', static fn (string $v): array => ['type' => 'arrow', 'from' => $v, 'to' => 'b']],
			'to' => ['to', static fn (string $v): array => ['type' => 'arrow', 'from' => 'a', 'to' => $v]],
		];
	}

	/** @param \Closure(string): array $element */
	#[DataProvider('elementIdFields')]
	public function testElementIdsAreAtMost255Characters(string $field, \Closure $element): void {
		$validator = new SchemaValidator();
		$tools = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$tools[$tool->name] = $tool;
		}

		foreach (['create' => ['path' => 'a.whiteboard'], 'add_elements' => ['path' => 'a.whiteboard', 'etag' => 'e']] as $name => $base) {
			$this->assertNull($validator->validate($tools[$name]->inputSchema, $base + ['elements' => [$element(str_repeat('a', 255))]]), $name);
			$this->assertSame(
				"elements[0].$field must be at most 255 characters long",
				$validator->validate($tools[$name]->inputSchema, $base + ['elements' => [$element(str_repeat('a', 256))]]),
				$name,
			);
		}
	}

	public function testPublishesFourToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive];
			$this->assertTrue(Level::Write->allows(Level::forTool($tool)), $tool->name);
		}
		$this->assertSame([
			'list' => [true, false],
			'read' => [true, false],
			'create' => [false, false],
			'add_elements' => [false, false],
		], $hints);
	}

	public function testListBoardsNewestFirst(): void {
		$old = $this->file('old.whiteboard', '', mtime: self::NOW - 7200);
		$new = $this->file('Plans/sprint.whiteboard', $this->board(), mtime: self::NOW - 60);
		$this->home->expects($this->once())->method('searchByMime')->with(self::MIME)->willReturn([$old, $new]);
		$this->home->method('getRelativePath')->willReturnCallback(static fn (string $path): string => substr($path, strlen('/alice/files')));
		$this->assertSame(['items' => [
			['path' => 'Plans/sprint.whiteboard', 'size' => strlen($this->board()), 'modified' => date('c', self::NOW - 60)],
			['path' => 'old.whiteboard', 'size' => 0, 'modified' => date('c', self::NOW - 7200)],
		]], $this->call('list')['structuredContent']);
	}

	public function testABoardInAShareWhoseContentTheUserMayNotSeeIsRefused(): void {
		$file = $this->file('Shared/plan.whiteboard', $this->board(), canSeeContent: false);
		$file->expects($this->never())->method('fopen');
		$file->expects($this->never())->method('putContent');
		$this->assertRefused('Not permitted: /Shared/plan.whiteboard', 'read', ['path' => 'Shared/plan.whiteboard']);
		$this->assertRefused('Not permitted: /Shared/plan.whiteboard', 'add_elements', [
			'path' => 'Shared/plan.whiteboard', 'etag' => 'e1', 'force' => true,
			'elements' => [['type' => 'rectangle', 'x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]],
		]);
	}

	public function testABoardInAShareWhoseContentTheUserMaySeeIsRead(): void {
		$this->file('Shared/plan.whiteboard', $this->board(), canSeeContent: true);
		$this->assertCount(5, $this->call('read', ['path' => 'Shared/plan.whiteboard'])['structuredContent']['elements']);
	}

	public function testReadFoldsLabelsAndNamesArrowEnds(): void {
		$this->file('sprint.whiteboard', $this->board(), 'etag-1');
		$result = $this->call('read', ['path' => '/sprint.whiteboard'])['structuredContent'];
		$this->assertSame('sprint.whiteboard', $result['path']);
		$this->assertSame('etag-1', $result['etag']);
		$this->assertSame([
			['id' => 'box', 'type' => 'rectangle', 'x' => 10, 'y' => 20, 'width' => 160, 'height' => 80, 'label' => 'Idea'],
			['id' => 'oval', 'type' => 'ellipse', 'x' => 300, 'y' => 20, 'width' => 100, 'height' => 100],
			['id' => 'arr', 'type' => 'arrow', 'x' => 90, 'y' => 60, 'width' => 260, 'height' => 10, 'from' => 'box', 'to' => 'oval'],
			['id' => 'pic', 'type' => 'image', 'x' => 500, 'y' => 0, 'width' => 64, 'height' => 64],
			['id' => 'note', 'type' => 'text', 'x' => 0, 'y' => 200, 'width' => 120, 'height' => 25, 'text' => 'Remember'],
		], $result['elements']);
	}

	public function testReadAnOlderWrappedBoardAndAnEmptyFile(): void {
		$this->file('wrapped.whiteboard', '{"data":{"elements":[{"id":"a","type":"ellipse","x":1,"y":2,"width":3,"height":4}],"files":[]}}');
		$this->file('empty.whiteboard', '');
		$this->assertSame(['a'], array_column($this->call('read', ['path' => 'wrapped.whiteboard'])['structuredContent']['elements'], 'id'));
		$this->assertSame([], $this->call('read', ['path' => 'empty.whiteboard'])['structuredContent']['elements']);
	}

	public function testPathErrors(): void {
		$this->file('broken.whiteboard', '{"elements": 5}');
		$this->assertRefused('Not a whiteboard: /notes.txt', 'read', ['path' => 'notes.txt']);
		$this->assertRefused('Not found: /missing.whiteboard', 'read', ['path' => 'missing.whiteboard']);
		$this->assertRefused('Not a readable board: /broken.whiteboard', 'read', ['path' => 'broken.whiteboard']);
		$this->assertRefused('path must not contain ".."', 'read', ['path' => '../x.whiteboard']);
	}

	public function testABoardTooLargeByItsCachedSizeIsNotOpened(): void {
		$file = $this->file('big.whiteboard', $this->board(), 'e1', self::NOW - 3600, 10 * 1024 * 1024 + 1);
		$file->expects($this->never())->method('fopen');
		$this->assertRefused('Board too large to read: /big.whiteboard', 'read', ['path' => 'big.whiteboard']);
	}

	public function testABoardLargerThanItsStaleCachedSizeIsRefused(): void {
		$this->file('big.whiteboard', '{"elements":[],"pad":"' . str_repeat('a', 10 * 1024 * 1024) . '"}', 'e1', self::NOW - 3600, 100);
		$this->assertRefused('Board too large to read: /big.whiteboard', 'read', ['path' => 'big.whiteboard']);
		$this->assertRefused('Board too large to read: /big.whiteboard', 'add_elements', ['path' => 'big.whiteboard', 'etag' => 'e1', 'elements' => [['type' => 'text', 'x' => 0, 'y' => 0, 'text' => 'x']]]);
		$this->assertSame([], $this->written);
	}

	public function testCreateABoardWithALabelledShapeAndAnArrow(): void {
		$result = $this->call('create', ['path' => 'Plans/sketch.whiteboard', 'elements' => [
			['type' => 'rectangle', 'id' => 'start', 'x' => 0, 'y' => 0, 'text' => 'Start'],
			['type' => 'ellipse', 'id' => 'end', 'x' => 400, 'y' => 0, 'width' => 100, 'height' => 100],
			['type' => 'arrow', 'from' => 'start', 'to' => 'end'],
			['type' => 'text', 'x' => 0, 'y' => 200, 'text' => "Two\nlines"],
		]])['structuredContent'];
		$this->assertSame('Plans/sketch.whiteboard', $result['path']);
		$this->assertSame('new-etag', $result['etag']);
		$board = $this->writtenBoard('Plans/sketch.whiteboard');
		$this->assertSame(['elements', 'files', 'scrollToContent'], array_keys($board));
		$elements = self::byId($board);
		[, , $arrowId, $textId] = $result['added'];
		$labelId = array_values(array_filter(array_keys($elements), static fn (string $id): bool => !in_array($id, $result['added'], true)))[0];

		$start = $elements['start'];
		$this->assertSame([160, 80], [$start['width'], $start['height']]);
		$this->assertSame([['type' => 'text', 'id' => $labelId], ['type' => 'arrow', 'id' => $arrowId]], $start['boundElements']);
		$this->assertSame(1, $start['version']);
		$this->assertIsInt($start['versionNonce']);
		$this->assertSame((self::NOW) * 1000, $start['updated']);
		$this->assertFalse($start['isDeleted']);

		$label = $elements[$labelId];
		$this->assertSame(['text', 'Start', 'start', 'center', 'middle'], [$label['type'], $label['text'], $label['containerId'], $label['textAlign'], $label['verticalAlign']]);
		$this->assertSame([60.0, 25.0, 20, 1], [$label['width'], $label['height'], $label['fontSize'], $label['fontFamily']]);
		$this->assertSame([50.0, 27.5], [$label['x'], $label['y']]);

		$arrow = $elements[$arrowId];
		// From the rectangle's right edge (x 160) to the ellipse's left edge (x 400), 4 px out,
		// along the line between their centres (80, 40) and (450, 50).
		$this->assertEqualsWithDelta(164.0, $arrow['x'], 0.1);
		$this->assertEqualsWithDelta(42.27, $arrow['y'], 0.1);
		$this->assertSame([0, 0], $arrow['points'][0]);
		$this->assertEqualsWithDelta(396.0, $arrow['x'] + $arrow['points'][1][0], 0.1);
		$this->assertEqualsWithDelta(48.54, $arrow['y'] + $arrow['points'][1][1], 0.1);
		$this->assertSame([4, 4], [$arrow['startBinding']['gap'], $arrow['endBinding']['gap']]);
		$this->assertSame(['start', 'end'], [$arrow['startBinding']['elementId'], $arrow['endBinding']['elementId']]);
		$this->assertSame([['type' => 'arrow', 'id' => $arrowId]], $elements['end']['boundElements']);

		$text = $elements[$textId];
		$this->assertSame([60.0, 50.0, null], [$text['width'], $text['height'], $text['containerId']]);
	}

	public function testCreateRefusesAnExistingPathAWrongExtensionAndAMissingFolder(): void {
		$this->file('taken.whiteboard', '');
		$this->assertRefused('Already exists: /taken.whiteboard', 'create', ['path' => 'taken.whiteboard']);
		$this->assertRefused('Not a whiteboard: /x.json', 'create', ['path' => 'x.json']);
		$this->assertRefused('Parent folder not found: /Nowhere', 'create', ['path' => 'Nowhere/x.whiteboard']);
		$this->assertSame([], $this->written);
	}

	public function testElementInputErrors(): void {
		$this->assertRefused('Unknown element: nosuch', 'create', ['path' => 'a.whiteboard', 'elements' => [['type' => 'arrow', 'from' => 'nosuch', 'to' => 'x']]]);
		$this->assertRefused('Element id already used: a', 'create', ['path' => 'a.whiteboard', 'elements' => [['type' => 'text', 'id' => 'a', 'x' => 0, 'y' => 0, 'text' => 'x'], ['type' => 'ellipse', 'id' => 'a', 'x' => 0, 'y' => 0]]]);
		$this->assertRefused('elements[0].text is required for a text element', 'create', ['path' => 'a.whiteboard', 'elements' => [['type' => 'text', 'x' => 0, 'y' => 0]]]);
		$this->assertRefused('elements[0].type must be rectangle, ellipse, diamond, text or arrow', 'create', ['path' => 'a.whiteboard', 'elements' => [['type' => 'star', 'x' => 0, 'y' => 0]]]);
		$this->assertRefused('elements[0].x and elements[0].y are required', 'create', ['path' => 'a.whiteboard', 'elements' => [['type' => 'ellipse']]]);
		$this->assertSame([], $this->written);
	}

	public function testAddElementsKeepsEverythingElse(): void {
		$file = $this->file('sprint.whiteboard', $this->board(), 'etag-1');
		$result = $this->call('add_elements', ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [
			['type' => 'diamond', 'id' => 'dec', 'x' => 0, 'y' => 400, 'text' => 'Go?'],
			['type' => 'arrow', 'from' => 'note', 'to' => 'dec'],
		]])['structuredContent'];
		[$decision, $arrowId] = $result['added'];
		$this->assertSame('dec', $decision);

		$raw = $this->written['sprint.whiteboard'];
		$this->assertStringContainsString('"appState":{}', $raw);
		$board = json_decode($raw, true);
		$before = json_decode($this->board(), true);
		$this->assertSame($before['files'], $board['files']);
		$this->assertSame(['kept' => true], $board['futureKey']);
		$elements = self::byId($board);
		foreach (['box', 'lbl', 'oval', 'arr', 'gone', 'pic'] as $id) {
			$this->assertSame(self::byId($before)[$id], $elements[$id], $id);
		}
		$note = $elements['note'];
		$this->assertSame(2, $note['version']);
		$this->assertSame([['type' => 'arrow', 'id' => $arrowId]], $note['boundElements']);
		$this->assertSame(self::NOW * 1000, $note['updated']);
		$this->assertSame('Remember', $note['text']);
		$this->assertCount(10, $board['elements']);
	}

	public function testAddElementsToAnArrowTargetThatIsDeletedOrAnArrow(): void {
		$this->file('sprint.whiteboard', $this->board(), 'etag-1');
		$this->assertRefused('Unknown element: gone', 'add_elements', ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'arrow', 'from' => 'box', 'to' => 'gone']]]);
		$this->assertRefused('Unknown element: arr', 'add_elements', ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'arrow', 'from' => 'arr', 'to' => 'box']]]);
		$this->assertRefused('Element id already used: box', 'add_elements', ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'rectangle', 'id' => 'box', 'x' => 0, 'y' => 0]]]);
		$this->assertArrayNotHasKey('sprint.whiteboard', $this->written);
	}

	public function testAStaleEtagIsRefused(): void {
		$this->file('sprint.whiteboard', $this->board(), 'etag-2');
		$this->assertRefused('Board changed since it was read: /sprint.whiteboard', 'add_elements', ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'text', 'x' => 0, 'y' => 0, 'text' => 'x']]]);
		$this->assertArrayNotHasKey('sprint.whiteboard', $this->written);
	}

	public function testARecentlySavedBoardNeedsForce(): void {
		$this->file('sprint.whiteboard', $this->board(), 'etag-1', self::NOW - 60);
		$add = ['path' => 'sprint.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'text', 'x' => 0, 'y' => 0, 'text' => 'x']]];
		$this->assertRefused('Board was saved recently and may be open in a browser, which would erase the new elements: /sprint.whiteboard. Pass force to write anyway.', 'add_elements', $add);
		$this->assertArrayNotHasKey('sprint.whiteboard', $this->written);
		$this->assertSame(['gen1'], $this->call('add_elements', $add + ['force' => true])['structuredContent']['added']);
	}

	public function testAddElementsToAnEmptyFile(): void {
		$this->file('empty.whiteboard', '', 'etag-1');
		$this->call('add_elements', ['path' => 'empty.whiteboard', 'etag' => 'etag-1', 'elements' => [['type' => 'ellipse', 'x' => 0, 'y' => 0]]]);
		$board = $this->writtenBoard('empty.whiteboard');
		$this->assertSame(['elements', 'files', 'scrollToContent'], array_keys($board));
		$this->assertSame(['gen1'], array_column($board['elements'], 'id'));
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
			'list' => [false, ['items[].path']],
			'read' => [false, ['elements[].text', 'elements[].label']],
		], $marks);
	}
}
