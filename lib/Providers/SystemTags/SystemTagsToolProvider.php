<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\SystemTags;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagCreationForbiddenException;

/**
 * Collaborative tags on the user's files, under the systemtags app.
 *
 * Uses only the public OCP\SystemTag API. It makes the checks Nextcloud's own WebDAV tag interface
 * makes: a tag the user may not see does not exist for them, assigning needs canUserAssignTag(),
 * and tagging or untagging a file needs update permission on it.
 */
class SystemTagsToolProvider implements IToolProvider {
	private const OBJECT_TYPE = 'files';

	public function __construct(
		private ISystemTagManager $tags,
		private ISystemTagObjectMapper $mapper,
		private IRootFolder $rootFolder,
		private IUserManager $userManager,
	) {
	}

	public function getTools(ToolContext $context): array {
		$path = ['type' => 'string', 'minLength' => 1, 'description' => 'Path of a file or folder in the user\'s files, for example "Invoices/2026-11.pdf".'];
		$tag = ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Tag name, from systemtags_list_tags.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_tags', 'List tags',
				'List the collaborative tags the user can see, and whether the user may tag files with each. Pass path to list the tags of one file or folder.',
				$object(['path' => $path], []),
				readOnly: true,
				untrusted: ['items[].name'],
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'tag', 'Tag a file', 'Add a tag to a file or folder. Tags are shared: every user who can see the file sees its tags. Pass create true to create a missing tag, if Nextcloud allows the user to.',
				$object(['path' => $path, 'tag' => $tag, 'create' => ['type' => 'boolean', 'description' => 'Create the tag if it does not exist.']], ['path', 'tag']),
				destructive: false,
				openWorld: false,
				untrusted: ['tags[]'],
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'untag', 'Untag a file', 'Remove a tag from a file or folder. The tag itself stays.',
				$object(['path' => $path, 'tag' => $tag], ['path', 'tag']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				untrusted: ['tags[]'],
				loggedArguments: ['path'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return ToolResult::error('Not found: user ' . $userId);
		}
		$home = $this->rootFolder->getUserFolder($userId);
		return match ($name) {
			'list_tags' => $this->listTags($user, $home, $arguments),
			'tag' => $this->change($user, $home, $arguments, true),
			'untag' => $this->change($user, $home, $arguments, false),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listTags(IUser $user, Folder $home, array $arguments): ToolResult {
		if (isset($arguments['path'])) {
			$node = $this->node($home, self::path($arguments['path']));
			$tags = $this->tagsOf($node, $user);
		} else {
			$tags = $this->visible($user);
		}
		return ToolResult::list(array_map(fn (ISystemTag $tag): array => [
			'id' => $tag->getId(),
			'name' => $tag->getName(),
			'assignable' => $this->tags->canUserAssignTag($tag, $user),
		], $tags));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function change(IUser $user, Folder $home, array $arguments, bool $add): ToolResult {
		$path = self::path($arguments['path'] ?? null);
		$name = $arguments['tag'] ?? null;
		if (!is_string($name) || trim($name) === '') {
			throw new InvalidToolArgumentException('Missing required argument: tag');
		}
		$create = $arguments['create'] ?? false;
		if (!is_bool($create)) {
			throw new InvalidToolArgumentException('create must be a boolean');
		}
		$node = $this->node($home, $path);
		$tag = $this->find($user, $name) ?? ($add && $create ? $this->create($user, $name) : null);
		if ($tag === null) {
			throw new InvalidToolArgumentException('Not found: tag ' . $name);
		}
		if (!$this->tags->canUserAssignTag($tag, $user)) {
			throw new InvalidToolArgumentException('Not permitted: tag ' . $name);
		}
		// As Nextcloud's WebDAV tag interface: tagging or untagging a file needs update permission.
		if (($node->getPermissions() & Constants::PERMISSION_UPDATE) === 0) {
			throw new InvalidToolArgumentException('Not permitted: /' . $path);
		}
		if ($add) {
			$this->mapper->assignTags((string)$node->getId(), self::OBJECT_TYPE, [$tag->getId()]);
		} else {
			$this->mapper->unassignTags((string)$node->getId(), self::OBJECT_TYPE, [$tag->getId()]);
		}
		return ToolResult::data(['path' => $path, 'tags' => array_map(static fn (ISystemTag $t): string => $t->getName(), $this->tagsOf($node, $user))]);
	}

	/**
	 * A visible tag by its name: exact first, then ignoring case.
	 */
	private function find(IUser $user, string $name): ?ISystemTag {
		$visible = $this->visible($user);
		foreach ($visible as $tag) {
			if ($tag->getName() === $name) {
				return $tag;
			}
		}
		foreach ($visible as $tag) {
			if (mb_strtolower($tag->getName()) === mb_strtolower($name)) {
				return $tag;
			}
		}
		return null;
	}

	private function create(IUser $user, string $name): ISystemTag {
		if (!$this->tags->canUserCreateTag($user)) {
			throw new InvalidToolArgumentException('Not permitted: create tag ' . $name);
		}
		try {
			return $this->tags->createTag($name, true, true, $user);
		} catch (TagAlreadyExistsException) {
			// Created in the meantime, or exists but is not visible to the user.
			return $this->find($user, $name) ?? throw new InvalidToolArgumentException('Not found: tag ' . $name);
		} catch (TagCreationForbiddenException) {
			throw new InvalidToolArgumentException('Not permitted: create tag ' . $name);
		}
	}

	/**
	 * @return list<ISystemTag> the tags the user may see, by name
	 */
	private function visible(IUser $user): array {
		$tags = array_values(array_filter($this->tags->getAllTags(), fn (ISystemTag $tag): bool => $this->tags->canUserSeeTag($tag, $user)));
		usort($tags, static fn (ISystemTag $a, ISystemTag $b): int => strcasecmp($a->getName(), $b->getName()));
		return $tags;
	}

	/**
	 * @return list<ISystemTag> the visible tags of a file, by name
	 */
	private function tagsOf(Node $node, IUser $user): array {
		$id = (string)$node->getId();
		$ids = $this->mapper->getTagIdsForObjects([$id], self::OBJECT_TYPE)[$id] ?? [];
		return array_values(array_filter($this->visible($user), static fn (ISystemTag $tag): bool => in_array($tag->getId(), $ids, true)));
	}

	private function node(Folder $home, string $path): Node {
		if ($path === '') {
			throw new InvalidToolArgumentException('path must name a file or folder');
		}
		try {
			return $home->get($path);
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: /' . $path);
		}
	}

	/**
	 * Normalizes a path relative to the user's home, as the Files provider does.
	 */
	private static function path(mixed $path): string {
		if (!is_string($path)) {
			throw new InvalidToolArgumentException($path === null ? 'Missing required argument: path' : 'path must be a string');
		}
		$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== '' && $s !== '.'));
		if (in_array('..', $segments, true) || str_contains($path, "\0")) {
			throw new InvalidToolArgumentException('path must not contain ".." or a NUL byte');
		}
		return implode('/', $segments);
	}
}
