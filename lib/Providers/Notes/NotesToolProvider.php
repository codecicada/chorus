<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Notes;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Notes\Service\Note;
use OCA\Notes\Service\NoteDoesNotExistException;
use OCA\Notes\Service\NoteNotWritableException;
use OCA\Notes\Service\NotesService;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;

/**
 * Notes from the Notes app.
 *
 * Notes has no OCP API, so this calls the app's internal OCA\Notes\Service\NotesService and
 * OCA\Notes\Service\Note (written against Notes 6.1.1). Chorus builds this provider only for
 * users with Notes enabled, so these classes are always there when it runs.
 */
class NotesToolProvider implements IToolProvider {
	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT = 200;
	public const MAX_READ_BYTES = 1048576;
	/** Characters, as JSON Schema counts them. Multibyte text this long is more than MAX_READ_BYTES. */
	public const MAX_CONTENT_LENGTH = 1048576;
	/** Characters of a title or category, which become file and folder names. */
	public const MAX_NAME_LENGTH = 255;

	public function __construct(
		private NotesService $notes,
	) {
	}

	public function getTools(ToolContext $context): array {
		$id = ['type' => 'integer', 'minimum' => 1, 'description' => 'Note id from notes_list.'];
		$fields = [
			'title' => ['type' => 'string', 'maxLength' => self::MAX_NAME_LENGTH, 'description' => 'Title. It is also the file name.'],
			'content' => ['type' => 'string', 'maxLength' => self::MAX_CONTENT_LENGTH, 'description' => 'The complete content, in Markdown.'],
			'category' => ['type' => 'string', 'maxLength' => self::MAX_NAME_LENGTH, 'description' => 'Category, a folder in the notes folder; "Work/Projects" nests. Empty for none.'],
			'favorite' => ['type' => 'boolean', 'description' => 'Whether the note is a favorite.'],
		];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list', 'List notes',
				'List notes, most recently changed first, without their content. With a query, every word must appear in the title, category or content.',
				$object([
					'query' => ['type' => 'string', 'description' => 'Words to look for.'],
					'category' => ['type' => 'string', 'description' => 'Only notes in this category; empty for notes without one.'],
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'At most this many notes. Default 50.'],
				], []),
				readOnly: true,
				untrusted: ['items[].title', 'items[].category'],
			),
			new ToolDefinition('read', 'Read a note', 'Read a note with its content, of at most 1 MiB.', $object(['id' => $id], ['id']), readOnly: true, untrusted: ['title', 'category', 'content'], loggedArguments: ['id']),
			new ToolDefinition(
				'create', 'Create a note',
				'Create a note. Without a title, the title comes from the first line of the content.',
				$object($fields, []),
				destructive: false,
				openWorld: false,
			),
			new ToolDefinition(
				'update', 'Update a note',
				'Change the given fields of a note and keep the rest. Content replaces the whole note.',
				$object(['id' => $id] + $fields, ['id']),
				destructive: true, idempotent: true,
				openWorld: false,
				untrusted: ['title', 'category', 'content'],
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'delete', 'Delete a note',
				'Delete a note. Its file goes to the trash bin when the Deleted files app is enabled.',
				$object(['id' => $id], ['id']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		return match ($name) {
			'list' => $this->list($userId, $arguments),
			'read' => $this->read($userId, self::id($arguments)),
			'create' => $this->create($userId, $arguments),
			'update' => $this->update($userId, self::id($arguments), $arguments),
			'delete' => $this->delete($userId, self::id($arguments)),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function list(string $userId, array $arguments): ToolResult {
		$query = self::string($arguments, 'query');
		$category = self::string($arguments, 'category');
		$limit = $arguments['limit'] ?? self::DEFAULT_LIMIT;
		if (!is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to ' . self::MAX_LIMIT);
		}
		$notes = ($query !== null && trim($query) !== '')
			? $this->notes->search($userId, $query)
			: array_values($this->notes->getAll($userId)['notes']);
		if ($category !== null) {
			$notes = array_filter($notes, static fn (Note $note): bool => $note->getCategory() === $category);
		}
		usort($notes, static fn (Note $a, Note $b): int => [$b->getModified(), $b->getId()] <=> [$a->getModified(), $a->getId()]);
		return ToolResult::list(array_map(static fn (Note $note): array => self::fields($note), array_slice($notes, 0, $limit)));
	}

	private function read(string $userId, int $id): ToolResult {
		$note = $this->get($userId, $id);
		self::assertCanSeeContent($note, $id);
		$file = $note->getFile();
		$size = $file->getSize();
		if ($size <= self::MAX_READ_BYTES) {
			// The cached size can be stale, for example on external storage. Measure the file
			// through a stream before Note::getContent() loads all of it. Note::getContent() still
			// gives the text, so the Notes app's own fix-ups (encoding, byte order marks) apply.
			$size = self::sizeIfLarger($file, self::MAX_READ_BYTES) ?? $size;
		}
		if ($size > self::MAX_READ_BYTES) {
			return ToolResult::error('The note has ' . $size . ' bytes. This tool reads at most ' . self::MAX_READ_BYTES . ' bytes.');
		}
		return ToolResult::data(self::fields($note, withContent: true));
	}

	/**
	 * Returns the file's size when it is larger than $max, or null when it is not. Reads at most
	 * $max + 1 bytes and keeps none of them. A stream that reports no larger size gives the bytes
	 * read, $max + 1.
	 *
	 * @throws NotPermittedException
	 */
	private static function sizeIfLarger(File $file, int $max): ?int {
		$handle = $file->fopen('rb');
		if ($handle === false) {
			// Note::getContent() opens the file again and reports the failure.
			return null;
		}
		try {
			$read = 0;
			while ($read <= $max && ($chunk = fread($handle, min(65536, $max + 1 - $read))) !== false && $chunk !== '') {
				$read += strlen($chunk);
			}
			if ($read <= $max) {
				return null;
			}
			// Some storage streams report no size, or a stale one. Reading on to count the rest
			// would have no bound, so the bytes read stand in for the size.
			$stat = fstat($handle);
			return max(is_array($stat) ? (int)$stat['size'] : 0, $read);
		} finally {
			fclose($handle);
		}
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function create(string $userId, array $arguments): ToolResult {
		$title = self::string($arguments, 'title') ?? '';
		$content = self::string($arguments, 'content') ?? '';
		if (trim($title) === '' && trim($content) === '') {
			throw new InvalidToolArgumentException('Give a title or content');
		}
		if (trim($title) === '') {
			$title = $this->notes->getTitleFromContent($content);
		}
		$favorite = self::bool($arguments, 'favorite');
		return $this->write($userId, null, function () use ($userId, $title, $content, $arguments, $favorite): int {
			$note = $this->notes->create($userId, $title, self::string($arguments, 'category') ?? '');
			if ($content !== '') {
				$note->setContent($content);
			}
			if ($favorite === true) {
				$note->setFavorite(true);
			}
			return $note->getId();
		});
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function update(string $userId, int $id, array $arguments): ToolResult {
		$title = self::string($arguments, 'title');
		$content = self::string($arguments, 'content');
		$category = self::string($arguments, 'category');
		$favorite = self::bool($arguments, 'favorite');
		if ($title === null && $content === null && $category === null && $favorite === null) {
			throw new InvalidToolArgumentException('Give at least one field to change');
		}
		if ($title !== null && trim($title) === '') {
			throw new InvalidToolArgumentException('title must not be empty');
		}
		$note = $this->writableNote($userId, $id);
		// The result holds the note's content, so a note the user may not see is refused before
		// anything is written.
		self::assertCanSeeContent($note, $id);
		return $this->write($userId, $id, function () use ($note, $title, $content, $category, $favorite): int {
			if ($title !== null || $category !== null) {
				$note->setTitleCategory($title ?? $note->getTitle(), $category);
			}
			if ($content !== null) {
				$note->setContent($content);
			}
			if ($favorite !== null) {
				$note->setFavorite($favorite);
			}
			return $note->getId();
		});
	}

	private function delete(string $userId, int $id): ToolResult {
		self::assertCanDelete($this->writableNote($userId, $id), $id);
		try {
			$this->notes->delete($userId, $id);
		} catch (NoteDoesNotExistException) {
			throw self::notFound($id);
		} catch (NoteNotWritableException|NotPermittedException) {
			throw self::readOnly($id);
		}
		return ToolResult::data(['deleted' => $id]);
	}

	/**
	 * Runs a write and returns the note as stored afterwards. The Notes app's refusals become
	 * tool errors.
	 *
	 * @param callable(): int $write returns the note id
	 */
	private function write(string $userId, ?int $id, callable $write): ToolResult {
		try {
			$id = $write();
		} catch (NoteNotWritableException|NotPermittedException) {
			throw $id === null ? new InvalidToolArgumentException('Cannot create a note here') : self::readOnly($id);
		}
		return ToolResult::data(self::fields($this->get($userId, $id), withContent: true));
	}

	/**
	 * Refuses a note in a share whose content the user may not see: download disabled, with the
	 * admin setting shareapi_allow_view_without_download off. Nextcloud enforces this in WebDAV
	 * (OCA\DAV\DAV\ViewOnlyPlugin), not in the file API the Notes app reads through, so the
	 * provider checks it itself.
	 */
	private static function assertCanSeeContent(Note $note, int $id): void {
		$storage = $note->getFile()->getStorage();
		if (!$storage->instanceOfStorage(ISharedStorage::class)) {
			return;
		}
		/** @var ISharedStorage $storage */
		if (!$storage->getShare()->canSeeContent()) {
			throw new InvalidToolArgumentException('Not permitted: note ' . $id);
		}
	}

	/**
	 * Refuses a note inside a share with download disabled, as files_delete does. An empty internal
	 * path is the share itself: deleting it only leaves the share.
	 */
	private static function assertCanDelete(Note $note, int $id): void {
		$file = $note->getFile();
		$storage = $file->getStorage();
		if ($file->getInternalPath() === '' || !$storage->instanceOfStorage(ISharedStorage::class)) {
			return;
		}
		/** @var ISharedStorage $storage */
		if (!$storage->getShare()->canDownload()) {
			throw new InvalidToolArgumentException('Not permitted: note ' . $id);
		}
	}

	private function writableNote(string $userId, int $id): Note {
		$note = $this->get($userId, $id);
		if ($note->getReadOnly()) {
			throw self::readOnly($id);
		}
		return $note;
	}

	private function get(string $userId, int $id): Note {
		try {
			return $this->notes->get($userId, $id);
		} catch (NoteDoesNotExistException) {
			throw self::notFound($id);
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function fields(Note $note, bool $withContent = false): array {
		$fields = [
			'id' => $note->getId(),
			'title' => $note->getTitle(),
			'category' => $note->getCategory(),
			'favorite' => $note->getFavorite(),
			'modified' => date(DATE_ATOM, $note->getModified()),
			'readonly' => $note->getReadOnly(),
		];
		if ($withContent) {
			$fields['content'] = $note->getContent();
		}
		return $fields;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function id(array $arguments): int {
		$id = $arguments['id'] ?? null;
		if (!is_int($id) || $id < 1) {
			throw new InvalidToolArgumentException($id === null ? 'Missing required argument: id' : 'id must be a positive integer');
		}
		return $id;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function string(array $arguments, string $key): ?string {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function bool(array $arguments, string $key): ?bool {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_bool($value)) {
			throw new InvalidToolArgumentException($key . ' must be a boolean');
		}
		return $value;
	}

	private static function notFound(int $id): InvalidToolArgumentException {
		return new InvalidToolArgumentException('Not found: note ' . $id);
	}

	private static function readOnly(int $id): InvalidToolArgumentException {
		return new InvalidToolArgumentException('Note is read-only: ' . $id);
	}
}
