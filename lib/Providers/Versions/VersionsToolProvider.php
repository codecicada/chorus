<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Versions;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Files_Versions\Versions\IMetadataVersion;
use OCA\Files_Versions\Versions\IVersion;
use OCA\Files_Versions\Versions\IVersionManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IDateTimeZone;
use OCP\Lock\LockedException;
use Sabre\DAV\Exception\Forbidden;

/**
 * Old versions of the user's files, under the files_versions app.
 *
 * Nextcloud has no public API for versions, so this provider calls the app's internal
 * OCA\Files_Versions\Versions\IVersionManager (getVersionsForFile and rollback) and reads what it
 * returns through IVersion and IMetadataVersion. The manager picks the backend of the file's
 * storage, such as LegacyVersionsBackend, and the backend checks that the user may update the file
 * before a rollback. Chorus builds this provider only for users with files_versions enabled, so
 * these classes are always there when it runs.
 */
class VersionsToolProvider implements IToolProvider {
	public function __construct(
		private IVersionManager $versions,
		private IRootFolder $rootFolder,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$path = ['type' => 'string', 'description' => 'Path of a file in the user\'s files, for example "Documents/notes.md".'];

		return [
			new ToolDefinition(
				'list', 'List versions of a file',
				'List the versions Nextcloud keeps of a file, newest first, with the current one marked. It gives the date, size, author and label of each, not the content.',
				['type' => 'object', 'properties' => ['path' => $path], 'required' => ['path']],
				readOnly: true,
				untrusted: ['items[].author', 'items[].label'],
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'restore', 'Restore a version of a file',
				'Replace the content of a file with one of its old versions. Nextcloud keeps the replaced content as a version, named in replacedRevision, so the restore can be undone; but versions expire, so not forever. replacedRevision is null if no such version was found.',
				[
					'type' => 'object',
					'properties' => [
						'path' => $path,
						'revision' => ['type' => 'string', 'description' => 'A revision of this file, from files_versions_list.'],
					],
					'required' => ['path', 'revision'],
				],
				destructive: true,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['path', 'revision'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$path = self::path($arguments['path'] ?? null);
		$home = $this->rootFolder->getUserFolder($context->getUserId());

		try {
			return match ($name) {
				'list' => $this->list($home, $path, $context),
				'restore' => $this->restore($home, $path, $arguments['revision'] ?? null, $context),
				default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
			};
		} catch (NotFoundException) {
			return ToolResult::error('Not found: /' . $path);
		} catch (Forbidden) {
			// Thrown by the backend, not by OCP: the user may see the file but not update it.
			return ToolResult::error('Not permitted: /' . $path . '. Restoring a version needs permission to edit the file.');
		} catch (LockedException) {
			return ToolResult::error('File is locked: /' . $path);
		}
	}

	private function list(Folder $home, string $path, ToolContext $context): ToolResult {
		$file = $home->get($path);
		if (!$file instanceof File) {
			return ToolResult::error('Not a file: /' . $path);
		}
		$versions = $this->versions->getVersionsForFile($context->user, $file);
		usort($versions, static fn (IVersion $a, IVersion $b): int => $b->getTimestamp() <=> $a->getTimestamp());
		$zone = $this->dateTimeZone->getTimeZone(false, $context->getUserId());
		return ToolResult::list(array_map(static fn (IVersion $version): array => [
			'revision' => (string)$version->getRevisionId(),
			'current' => self::isCurrent($version, $file),
			'modified' => self::date($version->getTimestamp(), $zone),
			'size' => $version->getSize(),
			'mimetype' => $version->getMimeType(),
			'author' => self::metadata($version, 'author'),
			'label' => self::metadata($version, 'label'),
		], $versions));
	}

	private function restore(Folder $home, string $path, mixed $revision, ToolContext $context): ToolResult {
		if (!is_string($revision)) {
			throw new InvalidToolArgumentException('revision must be a string');
		}
		$file = $home->get($path);
		if (!$file instanceof File) {
			return ToolResult::error('Not a file: /' . $path);
		}
		// Only a version the backend itself lists for this file is ever rolled back to.
		$version = $this->find($file, $context, static fn (IVersion $version): bool => (string)$version->getRevisionId() === $revision);
		if ($version === null) {
			return ToolResult::error('Not found: revision ' . $revision . ' of /' . $path);
		}
		if (self::isCurrent($version, $file)) {
			return ToolResult::error('Already the current version: ' . $revision . ' of /' . $path);
		}

		// Read again, right before the rollback: Nextcloud names the version it makes of the replaced
		// content by the file's modification time at that moment, and another client may just have saved.
		$before = $home->get($path);
		// false when nothing was restored. IVersionBackend declares no return type and some backends
		// return nothing: then a changed ETag is the proof.
		$done = $this->versions->rollback($version);
		if ($done === false || ($done === null && $home->get($path)->getEtag() === $before->getEtag())) {
			return ToolResult::error('Not restored: Nextcloud could not restore revision ' . $revision . ' of /' . $path);
		}
		return ToolResult::data([
			'path' => '/' . $path,
			'revision' => $revision,
			'replacedRevision' => $this->replacedRevision($home, $path, $before->getMTime(), $context),
		]);
	}

	/**
	 * The revision that holds the content a restore replaced, or null. Nextcloud does not report
	 * whether it kept that content, so look for it. The file is restored by now: a failure here must
	 * not make the restore look failed.
	 */
	private function replacedRevision(Folder $home, string $path, int $replaced, ToolContext $context): ?string {
		try {
			$file = $home->get($path);
			$kept = $file instanceof File
				? $this->find($file, $context, static fn (IVersion $version): bool => $version->getTimestamp() === $replaced)
				: null;
			return $kept === null ? null : (string)$kept->getRevisionId();
		} catch (\Exception) {
			return null;
		}
	}

	/**
	 * The first version of the file that matches, or null.
	 *
	 * @param callable(IVersion): bool $matches
	 */
	private function find(File $file, ToolContext $context, callable $matches): ?IVersion {
		foreach ($this->versions->getVersionsForFile($context->user, $file) as $version) {
			if ($matches($version)) {
				return $version;
			}
		}
		return null;
	}

	/**
	 * Nextcloud lists the file as it is now among its versions, under its modification time.
	 */
	private static function isCurrent(IVersion $version, File $file): bool {
		return $version->getTimestamp() === $file->getMTime();
	}

	private static function metadata(IVersion $version, string $key): ?string {
		$value = $version instanceof IMetadataVersion ? $version->getMetadataValue($key) : null;
		return $value === '' ? null : $value;
	}

	private static function date(int $timestamp, \DateTimeZone $zone): string {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->format('c');
	}

	/**
	 * Normalizes a path relative to the user's home, by the Files provider's rules: ".." is rejected,
	 * so a path cannot leave the home folder.
	 */
	private static function path(mixed $path): string {
		if (!is_string($path)) {
			throw new InvalidToolArgumentException('path must be a string');
		}
		if (str_contains($path, "\0")) {
			throw new InvalidToolArgumentException('path must not contain a NUL byte');
		}
		$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== '' && $s !== '.'));
		if (in_array('..', $segments, true)) {
			throw new InvalidToolArgumentException('path must not contain ".."');
		}
		if ($segments === []) {
			throw new InvalidToolArgumentException('path must name a file');
		}
		return implode('/', $segments);
	}
}
