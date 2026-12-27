<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Whiteboard;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\IDateTimeZone;
use OCP\Security\ISecureRandom;

/**
 * Boards from the Whiteboard app.
 *
 * A board is a .whiteboard file of Excalidraw JSON in the user's files, so this provider uses only
 * the public OCP\Files API, and no class of the Whiteboard app. A browser that has a board open
 * saves its whole scene and drops elements written since it loaded, so writes check the board's
 * ETag and refuse a board saved in the last few minutes unless forced.
 */
class WhiteboardToolProvider implements IToolProvider {
	private const MIME = 'application/vnd.excalidraw+json';
	private const SUFFIX = '.whiteboard';
	private const RECENT_SECONDS = 300;
	private const MAX_BYTES = 10 * 1024 * 1024;
	private const MAX_TEXT_LENGTH = 4096;
	private const MAX_ID_LENGTH = 255;

	public function __construct(
		private IRootFolder $rootFolder,
		private ITimeFactory $time,
		private ISecureRandom $random,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$path = ['type' => 'string', 'minLength' => 1, 'description' => 'Path of the .whiteboard file in the user\'s files, for example "Plans/sprint.whiteboard".'];
		$elements = [
			'type' => 'array',
			'minItems' => 1,
			'maxItems' => 200,
			'description' => 'Elements to draw. Shapes: rectangle, ellipse, diamond, with x and y (top left), optional width and height (default 160 by 80) and text, shown as a label. text: x, y and text. arrow: from and to, ids of shapes or texts on the board or in this call; it is drawn from edge to edge. Give an id to point arrows at an element of the same call.',
			'items' => [
				'type' => 'object',
				'required' => ['type'],
				'properties' => [
					'type' => ['type' => 'string', 'enum' => ['rectangle', 'ellipse', 'diamond', 'text', 'arrow']],
					'id' => ['type' => 'string', 'minLength' => 1, 'maxLength' => self::MAX_ID_LENGTH],
					'x' => ['type' => 'number'],
					'y' => ['type' => 'number'],
					'width' => ['type' => 'number', 'minimum' => 1],
					'height' => ['type' => 'number', 'minimum' => 1],
					'text' => ['type' => 'string', 'maxLength' => self::MAX_TEXT_LENGTH],
					'from' => ['type' => 'string', 'maxLength' => self::MAX_ID_LENGTH],
					'to' => ['type' => 'string', 'maxLength' => self::MAX_ID_LENGTH],
				],
			],
		];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];
		$openWarning = ' A browser that has the board open erases the new elements on its next save: ask the user to close the board first.';

		return [
			new ToolDefinition('list', 'List whiteboards', 'List the user\'s whiteboards, most recently changed first.', $object([], []), readOnly: true, untrusted: ['items[].path']),
			new ToolDefinition(
				'read', 'Read a whiteboard',
				'Read a whiteboard as a list of shapes, texts and arrows: labels are folded into their shape, arrows name the elements they connect. Returns the etag that whiteboard_add_elements needs.',
				$object(['path' => $path], ['path']),
				readOnly: true,
				untrusted: ['elements[].text', 'elements[].label'],
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'create', 'Create a whiteboard', 'Create a new whiteboard file, optionally with elements. Fails if the file exists.',
				$object(['path' => $path, 'elements' => $elements], ['path']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'add_elements', 'Add to a whiteboard',
				'Add shapes, texts and arrows to a whiteboard. Needs the etag from whiteboard_read. Refuses a board saved in the last five minutes unless force is true.' . $openWarning,
				$object([
					'path' => $path,
					'etag' => ['type' => 'string', 'minLength' => 1, 'description' => 'The etag from whiteboard_read.'],
					'elements' => $elements,
					'force' => ['type' => 'boolean', 'description' => 'Write even though the board was saved in the last five minutes.'],
				], ['path', 'etag', 'elements']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['path'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$home = $this->rootFolder->getUserFolder($userId);
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		if ($name === 'list') {
			return $this->list($home, $zone);
		}
		if (!in_array($name, ['read', 'create', 'add_elements'], true)) {
			throw new InvalidToolArgumentException('Unknown tool: ' . $name);
		}
		$path = self::path($arguments['path'] ?? null);
		try {
			return match ($name) {
				'read' => $this->read($home, $path, $zone),
				'create' => $this->create($home, $path, $arguments),
				'add_elements' => $this->addElements($home, $path, $arguments),
			};
		} catch (NotFoundException) {
			return ToolResult::error('Not found: /' . $path);
		} catch (NotPermittedException) {
			return ToolResult::error('Not permitted: /' . $path);
		}
	}

	private function list(Folder $home, \DateTimeZone $zone): ToolResult {
		$boards = array_values(array_filter($home->searchByMime(self::MIME), static fn ($node): bool => $node instanceof File));
		usort($boards, static fn (File $a, File $b): int => $b->getMTime() <=> $a->getMTime());
		return ToolResult::list(array_map(fn (File $file): array => [
			'path' => ltrim((string)$home->getRelativePath($file->getPath()), '/'),
			'size' => $file->getSize(),
			'modified' => self::time($file->getMTime(), $zone),
		], $boards));
	}

	private function read(Folder $home, string $path, \DateTimeZone $zone): ToolResult {
		$file = $this->file($home, $path);
		return ToolResult::data([
			'path' => $path,
			'etag' => $file->getEtag(),
			'modified' => self::time($file->getMTime(), $zone),
			'elements' => $this->board($file, $path)->compact(),
		]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function create(Folder $home, string $path, array $arguments): ToolResult {
		if ($home->nodeExists($path)) {
			return ToolResult::error('Already exists: /' . $path);
		}
		$slash = strrpos($path, '/');
		if ($slash !== false) {
			$parent = substr($path, 0, $slash);
			try {
				if (!$home->get($parent) instanceof Folder) {
					return ToolResult::error('Not a folder: /' . $parent);
				}
			} catch (NotFoundException) {
				return ToolResult::error('Parent folder not found: /' . $parent);
			}
		}
		$board = Board::empty();
		$added = isset($arguments['elements']) ? $board->add(self::elements($arguments), $this->newId(...), $this->nowMs()) : [];
		$file = $home->newFile($path, $board->toJson());
		return ToolResult::data(['path' => $path, 'etag' => $file->getEtag(), 'added' => $added]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function addElements(Folder $home, string $path, array $arguments): ToolResult {
		$etag = $arguments['etag'] ?? null;
		if (!is_string($etag) || $etag === '') {
			throw new InvalidToolArgumentException('Missing required argument: etag');
		}
		$force = $arguments['force'] ?? false;
		if (!is_bool($force)) {
			throw new InvalidToolArgumentException('force must be a boolean');
		}
		$file = $this->file($home, $path);
		if ($file->getEtag() !== $etag) {
			return ToolResult::error('Board changed since it was read: /' . $path);
		}
		if (!$force && $file->getMTime() > $this->time->getTime() - self::RECENT_SECONDS) {
			return ToolResult::error('Board was saved recently and may be open in a browser, which would erase the new elements: /' . $path . '. Pass force to write anyway.');
		}
		$board = $this->board($file, $path);
		$added = $board->add(self::elements($arguments), $this->newId(...), $this->nowMs());
		$file->putContent($board->toJson());
		$written = $home->get($path);
		return ToolResult::data(['path' => $path, 'etag' => $written->getEtag(), 'added' => $added]);
	}

	private function file(Folder $home, string $path): File {
		$file = $home->get($path);
		if (!$file instanceof File) {
			throw new NotFoundException($path);
		}
		return $file;
	}

	private function board(File $file, string $path): Board {
		self::assertCanSeeContent($file);
		if ($file->getSize() > self::MAX_BYTES) {
			throw new InvalidToolArgumentException('Board too large to read: /' . $path);
		}
		$content = self::boundedContent($file);
		if ($content === null) {
			throw new InvalidToolArgumentException('Board too large to read: /' . $path);
		}
		try {
			return Board::parse($content);
		} catch (\UnexpectedValueException) {
			throw new InvalidToolArgumentException('Not a readable board: /' . $path);
		}
	}

	/**
	 * Refuses a board in a share whose content the user may not see: download disabled, with the
	 * admin setting shareapi_allow_view_without_download off. Nextcloud enforces this in WebDAV
	 * (OCA\DAV\DAV\ViewOnlyPlugin), not in the file API, so the provider checks it itself.
	 *
	 * @throws NotPermittedException
	 */
	private static function assertCanSeeContent(File $file): void {
		$storage = $file->getStorage();
		if (!$storage->instanceOfStorage(ISharedStorage::class)) {
			return;
		}
		/** @var ISharedStorage $storage */
		if (!$storage->getShare()->canSeeContent()) {
			throw new NotPermittedException('Download of ' . $file->getPath() . ' is disabled');
		}
	}

	/**
	 * The file's content, or null if it is larger than MAX_BYTES. It reads through a stream and
	 * stops one byte past the cap, so a stale size in the file cache cannot make it load a larger
	 * file whole.
	 */
	private static function boundedContent(File $file): ?string {
		$handle = $file->fopen('rb');
		if ($handle === false) {
			throw new GenericFileException('Cannot open the board file');
		}
		try {
			$content = stream_get_contents($handle, self::MAX_BYTES + 1);
		} finally {
			fclose($handle);
		}
		if ($content === false) {
			throw new GenericFileException('Cannot read the board file');
		}
		return strlen($content) > self::MAX_BYTES ? null : $content;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<mixed>
	 */
	private static function elements(array $arguments): array {
		$elements = $arguments['elements'] ?? null;
		if (!is_array($elements) || $elements === [] || !array_is_list($elements)) {
			throw new InvalidToolArgumentException($elements === null ? 'Missing required argument: elements' : 'elements must be a non-empty list');
		}
		return $elements;
	}

	private function newId(): string {
		return $this->random->generate(20, ISecureRandom::CHAR_ALPHANUMERIC);
	}

	private function nowMs(): int {
		return $this->time->getTime() * 1000;
	}

	private static function time(int $timestamp, \DateTimeZone $zone): string {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->format('c');
	}

	/**
	 * Normalizes a path relative to the user's home, as the Files provider does, and requires the
	 * .whiteboard suffix.
	 */
	private static function path(mixed $path): string {
		if (!is_string($path)) {
			throw new InvalidToolArgumentException($path === null ? 'Missing required argument: path' : 'path must be a string');
		}
		if (str_contains($path, "\0")) {
			throw new InvalidToolArgumentException('path must not contain a NUL byte');
		}
		$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== '' && $s !== '.'));
		if (in_array('..', $segments, true)) {
			throw new InvalidToolArgumentException('path must not contain ".."');
		}
		$normalized = implode('/', $segments);
		if (!str_ends_with(strtolower($normalized), self::SUFFIX) || strlen($normalized) === strlen(self::SUFFIX)) {
			throw new InvalidToolArgumentException('Not a whiteboard: /' . $normalized);
		}
		return $normalized;
	}
}
