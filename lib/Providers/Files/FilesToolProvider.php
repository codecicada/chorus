<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Files\Documents\DocumentReader;
use OCA\Chorus\Providers\Files\Documents\TextParts;
use OCA\Chorus\Providers\Files\Search\FileSearch;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\IDateTimeZone;
use OCP\IPreview;
use OCP\IUserManager;
use OCP\Server;

/**
 * Create, read, update, move, copy, delete and search in the user's files, through the public OCP\Files API.
 *
 * Files is part of Nextcloud server, so this provider stays in Chorus. It is also the reference
 * example for provider authors.
 */
class FilesToolProvider implements IToolProvider {
	public const MAX_READ_BYTES = 1048576;
	/** Characters, as JSON Schema counts them. Multibyte text this long is more than MAX_READ_BYTES. */
	public const MAX_WRITE_LENGTH = 1048576;

	public function __construct(
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private IDateTimeZone $dateTimeZone,
		private IPreview $previews,
	) {
	}

	public function getTools(ToolContext $context): array {
		$path = [
			'type' => 'string',
			'description' => 'Path in the user\'s files, for example "Documents/notes.md". Use "/" for the top folder.',
		];
		$pathOnly = ['type' => 'object', 'properties' => ['path' => $path], 'required' => ['path']];
		$fromTo = [
			'type' => 'object',
			'properties' => [
				'from' => ['type' => 'string', 'description' => 'Path of the file or folder in the user\'s files, for example "Documents/report.pdf".'],
				'to' => ['type' => 'string', 'description' => 'The full new path, with the new name, for example "Archive/report.pdf". Nothing may exist there yet.'],
			],
			'required' => ['from', 'to'],
		];

		return [
			new ToolDefinition('list', 'List a folder', 'List the files and folders in one folder.', $pathOnly, readOnly: true, untrusted: ['items[].name'], loggedArguments: ['path']),
			new ToolDefinition('read', 'Read a text file', 'Read a UTF-8 text file of at most 1 MiB.', $pathOnly, readOnly: true, untrusted: ['*'], loggedArguments: ['path']),
			new ToolDefinition(
				'read_document',
				'Read an Office document',
				'Read the text of a DOCX, XLSX, PPTX, ODT, ODS or ODP document of at most 20 MiB. Long text comes in parts of 100,000 characters: the result gives part and parts. Headers, footers, footnotes, speaker notes and comments are left out.',
				[
					'type' => 'object',
					'properties' => ['path' => $path, 'part' => ['type' => 'integer', 'minimum' => 1, 'maximum' => TextParts::MAX_PARTS, 'description' => 'Which part to read. Default 1.']],
					'required' => ['path'],
				],
				readOnly: true,
				untrusted: ['*'],
				loggedArguments: ['path'],
			),
			new ToolDefinition('view_image', 'View an image', 'See an image file, scaled down to at most ' . ImageView::MAX_SIDE . ' pixels on its longest side.', $pathOnly, readOnly: true, untrusted: ['*'], loggedArguments: ['path']),
			new ToolDefinition(
				'write',
				'Write a text file',
				'Create a text file, or replace all content of an existing one. The parent folder must exist.',
				[
					'type' => 'object',
					'properties' => ['path' => $path, 'content' => ['type' => 'string', 'maxLength' => self::MAX_WRITE_LENGTH, 'description' => 'The complete new content.']],
					'required' => ['path', 'content'],
				],
				destructive: true,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['path'],
			),
			new ToolDefinition('create_folder', 'Create a folder', 'Create a folder. The parent folder must exist.', $pathOnly, destructive: false, openWorld: false, loggedArguments: ['path']),
			new ToolDefinition(
				'delete',
				'Delete a file or folder',
				'Delete a file or folder. With the Deleted files app enabled, it moves to the trash and the user can restore it.',
				$pathOnly,
				destructive: true,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['path'],
			),
			// Both can put data in a folder that other people share, so they need the delete grant.
			new ToolDefinition(
				'move',
				'Move or rename a file or folder',
				'Move a file or folder to a new path, or rename it. The parent folder of the new path must exist. Never replaces an existing file.',
				$fromTo,
				destructive: true,
				openWorld: false,
				loggedArguments: ['from', 'to'],
			),
			new ToolDefinition(
				'copy',
				'Copy a file or folder',
				'Copy a file, or a folder with all it holds, to a new path. A folder that holds a share cannot be copied. The parent folder of the new path must exist. Never replaces an existing file.',
				$fromTo,
				destructive: true,
				openWorld: false,
				loggedArguments: ['from', 'to'],
			),
			new ToolDefinition(
				'search',
				'Search files',
				'Find files and folders by name, type, modification date or tag, newest first. Give at least one of name, mimetype, modifiedAfter, modifiedBefore and tag; all given must match.',
				[
					'type' => 'object',
					'properties' => [
						'name' => ['type' => 'string', 'minLength' => 1, 'description' => 'Part of the file or folder name, any case.'],
						'mimetype' => ['type' => 'string', 'description' => 'A type such as "application/pdf", or a group such as "image".'],
						'modifiedAfter' => ['type' => 'string', 'description' => 'ISO 8601 date or date-time: modified at or after it. A date is midnight in the user\'s time zone.'],
						'modifiedBefore' => ['type' => 'string', 'description' => 'ISO 8601 date or date-time: modified before it.'],
						'tag' => ['type' => 'string', 'minLength' => 1, 'description' => 'A tag name, from systemtags_list_tags.'],
						'path' => ['type' => 'string', 'description' => 'A folder to search in. Default: all of the user\'s files.'],
						'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'At most this many results. Default 50.'],
					],
				],
				readOnly: true,
				untrusted: ['items[].name', 'items[].path'],
				loggedArguments: ['path'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		if ($name === 'search') {
			return $this->search($arguments, $context);
		}
		if ($name === 'move' || $name === 'copy') {
			return $this->moveOrCopy($name, $arguments, $context);
		}
		$path = $this->path($arguments['path'] ?? null);
		$home = $this->rootFolder->getUserFolder($context->getUserId());

		try {
			return match ($name) {
				'list' => $this->list($home, $path),
				'read' => $this->read($home, $path),
				'read_document' => Server::get(DocumentReader::class)->read($home, $path, $arguments),
				'view_image' => ImageView::run($this->previews, $home, $path),
				'write' => $this->write($home, $path, $arguments['content'] ?? null),
				'create_folder' => $this->createFolder($home, $path),
				'delete' => $this->delete($home, $path),
				default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
			};
		} catch (NotFoundException) {
			return ToolResult::error('Not found: /' . $path);
		} catch (NotPermittedException) {
			return ToolResult::error('Not permitted: /' . $path);
		}
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function search(array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$home = $this->rootFolder->getUserFolder($userId);
		$path = isset($arguments['path']) ? $this->path($arguments['path']) : '';
		try {
			$folder = $path === '' ? $home : $home->get($path);
		} catch (NotFoundException) {
			return ToolResult::error('Not found: /' . $path);
		}
		if (!$folder instanceof Folder) {
			return ToolResult::error('Not a folder: /' . $path);
		}
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return ToolResult::error('Not found: user ' . $userId);
		}
		// Dates without an offset are read, and modification times shown, in the user's time zone.
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		return ToolResult::list(FileSearch::run($home, $folder, $user, $arguments, $zone));
	}

	/**
	 * Normalizes a path relative to the user's home. Rejects ".." so a path cannot leave the home folder.
	 */
	private function path(mixed $path, string $argument = 'path'): string {
		if (!is_string($path)) {
			throw new InvalidToolArgumentException($argument . ' must be a string');
		}
		if (str_contains($path, "\0")) {
			throw new InvalidToolArgumentException($argument . ' must not contain a NUL byte');
		}
		$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== '' && $s !== '.'));
		if (in_array('..', $segments, true)) {
			throw new InvalidToolArgumentException($argument . ' must not contain ".."');
		}
		return implode('/', $segments);
	}

	private function list(Folder $home, string $path): ToolResult {
		$folder = $path === '' ? $home : $home->get($path);
		if (!$folder instanceof Folder) {
			return ToolResult::error('Not a folder: /' . $path);
		}
		$items = array_map(static fn (Node $node): array => [
			'name' => $node->getName(),
			'type' => $node instanceof Folder ? 'folder' : 'file',
			'size' => $node->getSize(),
			'mimetype' => $node->getMimetype(),
			'modified' => date(DATE_ATOM, $node->getMTime()),
		], $folder->getDirectoryListing());
		return ToolResult::data(['path' => '/' . $path, 'items' => $items]);
	}

	private function read(Folder $home, string $path): ToolResult {
		$file = $home->get($path);
		if (!$file instanceof File) {
			return ToolResult::error('Not a file: /' . $path);
		}
		self::assertCanSeeContent($file);
		if ($file->getSize() > self::MAX_READ_BYTES) {
			return ToolResult::error(sprintf('The file has %d bytes. This tool reads at most %d bytes.', $file->getSize(), self::MAX_READ_BYTES));
		}
		$content = self::readAtMost($file, self::MAX_READ_BYTES);
		if (is_int($content)) {
			return ToolResult::error(sprintf('The file has %d bytes. This tool reads at most %d bytes.', $content, self::MAX_READ_BYTES));
		}
		if (!mb_check_encoding($content, 'UTF-8')) {
			return ToolResult::error('Not a UTF-8 text file: /' . $path);
		}
		return ToolResult::text($content);
	}

	/**
	 * Refuses a file in a share whose content the user may not see: download disabled, with the
	 * admin setting shareapi_allow_view_without_download off. Nextcloud enforces this in WebDAV
	 * (OCA\DAV\DAV\ViewOnlyPlugin), not in the file API, so the provider checks it itself.
	 *
	 * @throws NotPermittedException
	 */
	public static function assertCanSeeContent(File $file): void {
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
	 * Reads a file through a stream and never holds more than $max + 1 bytes of it. The cached size
	 * can be stale, for example on external storage, so the stream has the last word.
	 *
	 * @return string|int the content, or the file's size in bytes when it is larger than $max. A
	 *                    stream that reports no larger size gives the bytes read, $max + 1.
	 * @throws NotPermittedException
	 * @throws GenericFileException
	 */
	private static function readAtMost(File $file, int $max): string|int {
		$handle = $file->fopen('rb');
		if ($handle === false) {
			throw new GenericFileException('Could not open ' . $file->getPath());
		}
		try {
			$content = stream_get_contents($handle, $max + 1);
			if ($content === false) {
				throw new GenericFileException('Could not read ' . $file->getPath());
			}
			if (strlen($content) <= $max) {
				return $content;
			}
			// Some storage streams report no size, or a stale one. Reading on to count the rest
			// would have no bound, so the bytes read stand in for the size.
			$stat = fstat($handle);
			$size = is_array($stat) ? (int)$stat['size'] : 0;
			return max($size, strlen($content));
		} finally {
			fclose($handle);
		}
	}

	private function write(Folder $home, string $path, mixed $content): ToolResult {
		if (!is_string($content)) {
			throw new InvalidToolArgumentException('content must be a string');
		}
		if ($path === '') {
			throw new InvalidToolArgumentException('path must name a file');
		}
		if ($home->nodeExists($path)) {
			$file = $home->get($path);
			if (!$file instanceof File) {
				return ToolResult::error('Not a file: /' . $path);
			}
			$file->putContent($content);
			return ToolResult::data(['path' => '/' . $path, 'size' => strlen($content), 'created' => false]);
		}
		$parentError = $this->checkParentFolder($home, $path);
		if ($parentError !== null) {
			return $parentError;
		}
		$home->newFile($path, $content);
		return ToolResult::data(['path' => '/' . $path, 'size' => strlen($content), 'created' => true]);
	}

	private function createFolder(Folder $home, string $path): ToolResult {
		if ($path === '') {
			throw new InvalidToolArgumentException('path must name a folder');
		}
		if ($home->nodeExists($path)) {
			return ToolResult::error('Already exists: /' . $path);
		}
		$parentError = $this->checkParentFolder($home, $path);
		if ($parentError !== null) {
			return $parentError;
		}
		$home->newFolder($path);
		return ToolResult::data(['path' => '/' . $path]);
	}

	/**
	 * Returns a tool error when the parent of a normalized path is missing or is not a folder.
	 * Nextcloud itself would create missing parents for newFolder() and refuse newFile() with
	 * NotPermittedException, so the provider checks first.
	 */
	private function checkParentFolder(Folder $home, string $path): ?ToolResult {
		$slash = strrpos($path, '/');
		if ($slash === false) {
			return null;
		}
		$parent = substr($path, 0, $slash);
		try {
			$node = $home->get($parent);
		} catch (NotFoundException) {
			// A file higher up makes the parent impossible to create; name that file instead.
			$file = $this->nearestFileAncestor($home, $parent);
			return ToolResult::error($file === null ? 'Parent folder not found: /' . $parent : 'Not a folder: /' . $file);
		}
		if (!$node instanceof Folder) {
			return ToolResult::error('Not a folder: /' . $parent);
		}
		return null;
	}

	/**
	 * Walks up from a missing path and returns the first existing ancestor if it is a file.
	 */
	private function nearestFileAncestor(Folder $home, string $path): ?string {
		while (($slash = strrpos($path, '/')) !== false) {
			$path = substr($path, 0, $slash);
			try {
				return $home->get($path) instanceof Folder ? null : $path;
			} catch (NotFoundException) {
				// Keep walking up.
			}
		}
		return null;
	}

	/**
	 * @param 'move'|'copy' $action
	 * @param array<string, mixed> $arguments
	 */
	private function moveOrCopy(string $action, array $arguments, ToolContext $context): ToolResult {
		// Nextcloud reads a backslash as a slash, so the checks must see the path it will use.
		$slashes = static fn (mixed $path): mixed => is_string($path) ? str_replace('\\', '/', $path) : $path;
		$from = $this->path($slashes($arguments['from'] ?? null), 'from');
		$to = $this->path($slashes($arguments['to'] ?? null), 'to');
		if ($from === '') {
			throw new InvalidToolArgumentException('Refusing to ' . $action . ' the top folder');
		}
		if ($to === '') {
			throw new InvalidToolArgumentException('to must name a file or folder');
		}
		$home = $this->rootFolder->getUserFolder($context->getUserId());
		try {
			return $this->checkParentFolder($home, $to)
				?? (new FileMover($this->rootFolder))->run($action, $home, $from, $to);
		} catch (NotPermittedException) {
			return ToolResult::error(sprintf('Not permitted: /%s to /%s', $from, $to));
		}
	}

	private function delete(Folder $home, string $path): ToolResult {
		if ($path === '') {
			throw new InvalidToolArgumentException('Refusing to delete the top folder');
		}
		$node = $home->get($path);
		// Items in a share without download follow the rule of files_move. An empty internal path is
		// the share itself: deleting it only leaves the share.
		if ($node->getInternalPath() !== '' && FileMover::isWithheld($node->getStorage())) {
			return ToolResult::error('Not permitted: /' . $path);
		}
		$node->delete();
		return ToolResult::data(['deleted' => '/' . $path]);
	}
}
