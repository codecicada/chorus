<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Trash;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Files_Trashbin\Trash\ITrashItem;
use OCA\Files_Trashbin\Trash\ITrashManager;
use OCP\Files\FileInfo;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotPermittedException;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * List the user's deleted files and restore them, under the files_trashbin app (Deleted files).
 *
 * The trash has no public OCP API. This calls the app's internal
 * OCA\Files_Trashbin\Trash\ITrashManager (listTrashRoot and restoreItem, Nextcloud 34 and 35),
 * which the web interface uses too and which merges the trash of every backend an app registers. No
 * tool deletes from the trash or empties it.
 */
class TrashToolProvider implements IToolProvider {
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 200;

	public function __construct(
		private ITrashManager $trash,
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
		private IDateTimeZone $dateTimeZone,
		private LoggerInterface $logger,
	) {
	}

	public function getTools(ToolContext $context): array {
		return [
			new ToolDefinition(
				'list',
				'List deleted files',
				'List the deleted files and folders in the user\'s trash, last deleted first. A deleted folder is one item, with everything in it.',
				[
					'type' => 'object',
					'properties' => [
						'name' => ['type' => 'string', 'minLength' => 1, 'description' => 'Part of the file or folder name, any case.'],
						'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'At most this many results. Default 50.'],
					],
				],
				readOnly: true,
				untrusted: ['items[].name', 'items[].originalPath'],
			),
			new ToolDefinition(
				'restore',
				'Restore a deleted file',
				'Restore a file or folder from the trash. It never overwrites: if the name is taken, the item gets a new one. If the original folder is gone, it goes to the top folder. The result gives the path where it landed.',
				[
					'type' => 'object',
					'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Item id, from files_trashbin_list.']],
					'required' => ['id'],
				],
				destructive: false,
				openWorld: false,
				untrusted: ['path', 'originalPath'],
				loggedArguments: ['id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return ToolResult::error('Not found: user ' . $userId);
		}
		return match ($name) {
			'list' => $this->list($user, $arguments),
			'restore' => $this->restore($user, $this->rootFolder->getUserFolder($userId), $arguments['id'] ?? null),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function list(IUser $user, array $arguments): ToolResult {
		// ITrashManager sorts by deletion time, newest first.
		$items = $this->trash->listTrashRoot($user);
		if (isset($arguments['name'])) {
			$name = (string)$arguments['name'];
			$items = array_filter($items, static fn (ITrashItem $item): bool => mb_stripos($item->getName(), $name) !== false);
		}
		$zone = $this->dateTimeZone->getTimeZone(false, $user->getUID());
		return ToolResult::list(array_map(static fn (ITrashItem $item): array => [
			'id' => (int)$item->getId(),
			'name' => $item->getName(),
			'type' => $item->getType() === FileInfo::TYPE_FOLDER ? 'folder' : 'file',
			'size' => $item->getSize(),
			'mimetype' => $item->getMimetype(),
			'originalPath' => self::originalPath($item),
			'deletedAt' => (new \DateTimeImmutable('@' . $item->getDeletedTime()))->setTimezone($zone)->format(DATE_ATOM),
		], array_slice($items, 0, (int)($arguments['limit'] ?? self::DEFAULT_LIMIT))));
	}

	/**
	 * The id is a file id, looked up among the user's own trash items, so no path from the client
	 * reaches the trash.
	 */
	private function restore(IUser $user, Folder $home, mixed $id): ToolResult {
		// The schema check also takes a whole number written as 42.0.
		if (is_float($id) && floor($id) === $id) {
			$id = (int)$id;
		}
		if (!is_int($id)) {
			throw new InvalidToolArgumentException('id must be an integer');
		}
		$item = $this->find($user, $id);
		if ($item === null) {
			return ToolResult::error('Not found in the trash: ' . $id);
		}
		$originalPath = self::originalPath($item);
		$failure = null;
		try {
			$this->trash->restoreItem($item);
		} catch (\Throwable $e) {
			$failure = $e;
		}
		// Nextcloud's default backend (LegacyTrashBackend) drops the result of Trashbin::restore(), and
		// ITrashManager has no way to say where the item went. A restored item keeps its file id, so
		// look it up by that. After an exception too: Nextcloud still runs listeners after the move.
		$node = $home->getFirstNodeById($id);
		$path = $node === null ? null : $home->getRelativePath($node->getPath());
		if ($path !== null) {
			if ($failure !== null) {
				$this->logger->warning('Restored trash item ' . $id . ', but Nextcloud reported an error afterwards', ['app' => 'chorus', 'exception' => $failure]);
			}
			return ToolResult::data(['id' => $id, 'path' => $path, 'originalPath' => $originalPath]);
		}
		if ($failure instanceof NotPermittedException) {
			return ToolResult::error('Not permitted: restore ' . $id);
		}
		if ($failure instanceof NotEnoughSpaceException) {
			return ToolResult::error('Not enough free space to restore ' . $id);
		}
		if ($failure !== null) {
			throw $failure;
		}
		return ToolResult::error($this->find($user, $id) !== null
			? 'Not restored: ' . $id . ' is still in the trash'
			: $id . ' left the trash, but was not found in the user\'s files');
	}

	private function find(IUser $user, int $id): ?ITrashItem {
		foreach ($this->trash->listTrashRoot($user) as $item) {
			if ((int)$item->getId() === $id) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * The path the item was deleted from, in the form the files tools use.
	 */
	private static function originalPath(ITrashItem $item): string {
		return '/' . ltrim($item->getOriginalLocation(), '/');
	}
}
