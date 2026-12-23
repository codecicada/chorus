<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files;

use OCA\Chorus\Provider\ToolResult;
use OCP\Files\Folder;
use OCP\Files\ForbiddenException;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\Lock\LockedException;

/**
 * Moves and copies files and folders for files_move and files_copy.
 *
 * Nextcloud's WebDAV server guards both actions with checks that Node::move() and Node::copy() do
 * not make, or make only in part, so this class makes them before it calls either.
 */
class FileMover {
	public function __construct(
		private IRootFolder $rootFolder,
	) {
	}

	/**
	 * @param 'move'|'copy' $action
	 * @param string $from normalized path in $home, not the top folder
	 * @param string $to normalized path in $home, not the top folder; its parent folder exists
	 */
	public function run(string $action, Folder $home, string $from, string $to): ToolResult {
		try {
			return $this->check($action, $home, $from, $to) ?? $this->relocate($action, $home, $from, $to);
		} catch (NotFoundException) {
			return ToolResult::error('Not found: /' . $from);
		} catch (NotPermittedException|ForbiddenException|InvalidPathException) {
			// ForbiddenException: a reserved name such as .htaccess, or a mount, such as a received
			// share, that cannot go to the target.
			return self::notPermitted($from, $to);
		} catch (LockedException) {
			return ToolResult::error(sprintf('Locked, try again later: /%s to /%s', $from, $to));
		}
	}

	/**
	 * Returns a tool error when the source or the target rules the action out.
	 *
	 * @throws InvalidPathException when Nextcloud forbids the new name
	 */
	private function check(string $action, Folder $home, string $from, string $to): ?ToolResult {
		$source = $home->get($from);
		// Node::move() and copy() would replace it.
		if ($home->nodeExists($to)) {
			return ToolResult::error('Already exists: /' . $to);
		}
		$parent = self::parentOf($to) === '' ? $home : $home->get(self::parentOf($to));
		if (!$parent instanceof Folder) {
			return ToolResult::error('Not a folder: /' . self::parentOf($to));
		}
		// Node::copy() would not notice, and never end.
		if ($source instanceof Folder && self::isInside($source, $from, $to, $parent)) {
			return ToolResult::error(sprintf('Cannot %s a folder into itself: /%s', $action, $from));
		}

		$storages = [$source->getPath() => $source->getStorage()];
		$mounts = $source instanceof Folder ? $this->rootFolder->getMountsIn($source->getPath()) : [];
		foreach ($mounts as $mount) {
			$storages[rtrim($mount->getMountPoint(), '/')] = $mount->getStorage();
		}
		foreach ($storages as $path => $storage) {
			if ($storage !== null && self::isWithheld($storage)) {
				return ToolResult::error('Not permitted: ' . $home->getRelativePath($path));
			}
		}
		// Node::copy() would leave out what is mounted below the folder, without an error.
		if ($action === 'copy' && $mounts !== []) {
			$path = rtrim($mounts[0]->getMountPoint(), '/');
			return ToolResult::error('Cannot copy a folder that holds a share or other storage: ' . $home->getRelativePath($path));
		}

		// Node::move() skips this for the top folder of a received share. A rename in the same folder
		// needs update permission instead, which it does check.
		if (self::parentOf($from) !== self::parentOf($to) && !$parent->isCreatable()) {
			return self::notPermitted($from, $to);
		}
		// Node::copy() does not check the new name.
		$parent->verifyPath(basename($to));
		return null;
	}

	private function relocate(string $action, Folder $home, string $from, string $to): ToolResult {
		$source = $home->get($from);
		$target = $home->getFullPath($to);
		if ($action === 'move') {
			$source->move($target);
		} else {
			try {
				$source->copy($target);
			} catch (NotPermittedException|ForbiddenException $e) {
				// A folder is copied file by file, and Nextcloud leaves what it copied before a failure.
				if ($home->nodeExists($to)) {
					return ToolResult::error('The copy failed and is incomplete: /' . $to);
				}
				throw $e;
			}
		}
		return ToolResult::data(['from' => '/' . $from, 'to' => '/' . $to]);
	}

	private static function notPermitted(string $from, string $to): ToolResult {
		return ToolResult::error(sprintf('Not permitted: /%s to /%s', $from, $to));
	}

	/** The parent of a normalized path; '' for the top folder. */
	private static function parentOf(string $path): string {
		$slash = strrpos($path, '/');
		return $slash === false ? '' : substr($path, 0, $slash);
	}

	/**
	 * Whether $to, in the folder $parent, lies in the folder $source. Paths alone do not tell: two
	 * received shares can be a folder and a folder inside it, mounted side by side. File ids are the
	 * same through every share.
	 */
	private static function isInside(Folder $source, string $from, string $to, Folder $parent): bool {
		if (str_starts_with($to, $from . '/') || $parent->getId() === $source->getId()) {
			return true;
		}
		foreach ($source->getById($parent->getId()) as $node) {
			if ($source->isSubNode($node)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a storage is a share with download disabled. Nextcloud enforces this in WebDAV
	 * (OCA\DAV\DAV\ViewOnlyPlugin), not in the file API. Like that plugin, this asks canDownload(),
	 * not canSeeContent(): a user who may view a file may still not keep a copy of it.
	 */
	private static function isWithheld(IStorage $storage): bool {
		if (!$storage->instanceOfStorage(ISharedStorage::class)) {
			return false;
		}
		/** @var ISharedStorage $storage */
		return !$storage->getShare()->canDownload();
	}
}
