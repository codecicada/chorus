<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Collectives;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Collectives\Db\Collective;
use OCA\Collectives\Model\PageInfo;
use OCA\Collectives\Service\CollectiveService;
use OCA\Collectives\Service\MissingDependencyException;
use OCA\Collectives\Service\NotFoundException;
use OCA\Collectives\Service\NotPermittedException;
use OCA\Collectives\Service\PageService;
use OCP\Files\File;
use OCP\Files\GenericFileException;
use OCP\IDateTimeZone;

/**
 * Pages of the Collectives app.
 *
 * Collectives has no OCP API, so this calls the app's internal OCA\Collectives\Service\
 * CollectiveService and PageService (written against Collectives 4.8.0). They check that the user
 * is a member of the collective and, for writes, that the member's level may edit. A page is a
 * Markdown file: its content is read and written through the file PageService hands out, as the
 * Text editor does, and Text resolves a write made while someone edits the page. Chorus builds
 * this provider only for users with Collectives enabled, so these classes are always there when it
 * runs.
 */
class CollectivesToolProvider implements IToolProvider {
	private const MAX_BYTES = 2 * 1024 * 1024;

	public function __construct(
		private CollectiveService $collectives,
		private PageService $pages,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$collectiveId = ['type' => 'integer', 'minimum' => 1, 'description' => 'Collective id from collectives_list_collectives.'];
		$pageId = ['type' => 'integer', 'minimum' => 1, 'description' => 'Page id from collectives_list_pages.'];
		$content = ['type' => 'string', 'maxLength' => self::MAX_BYTES, 'description' => 'The whole page, in Markdown.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition('list_collectives', 'List collectives', 'List the collectives the user is a member of, and whether the user may edit each.', $object([], []), readOnly: true, untrusted: ['items[].name', 'items[].emoji']),
			new ToolDefinition(
				'list_pages', 'List pages',
				'List the pages of a collective. The landing page has parentId 0; other pages name their parent page. Pass query to keep pages whose title contains it.',
				$object(['collectiveId' => $collectiveId, 'query' => ['type' => 'string', 'minLength' => 1, 'description' => 'Part of a page title, any case.']], ['collectiveId']),
				readOnly: true,
				untrusted: ['items[].title', 'items[].emoji', 'items[].lastUser'],
				loggedArguments: ['collectiveId'],
			),
			new ToolDefinition(
				'read_page', 'Read a page', 'Read a page\'s Markdown, with the etag that collectives_update_page needs.',
				$object(['collectiveId' => $collectiveId, 'pageId' => $pageId], ['collectiveId', 'pageId']),
				readOnly: true,
				untrusted: ['title', 'emoji', 'lastUser', 'content'],
				loggedArguments: ['collectiveId', 'pageId'],
			),
			new ToolDefinition(
				'create_page', 'Create a page', 'Create a page in a collective, under the landing page or under parentId, optionally with Markdown content.',
				$object([
					'collectiveId' => $collectiveId,
					'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Page title.'],
					'parentId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the parent page. Default: the landing page.'],
					'content' => $content,
				], ['collectiveId', 'title']),
				destructive: false,
				openWorld: true,
				loggedArguments: ['collectiveId', 'parentId'],
			),
			new ToolDefinition(
				'update_page', 'Update a page',
				'Replace the whole content of a page. Needs the etag from collectives_read_page. If someone is editing the page, their editor asks them to resolve the change.',
				$object(['collectiveId' => $collectiveId, 'pageId' => $pageId, 'etag' => ['type' => 'string', 'minLength' => 1, 'description' => 'The etag from collectives_read_page.'], 'content' => $content], ['collectiveId', 'pageId', 'etag', 'content']),
				destructive: true, idempotent: true,
				openWorld: true,
				loggedArguments: ['collectiveId', 'pageId'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		try {
			if ($name === 'list_collectives') {
				return $this->listCollectives($userId);
			}
			if (!in_array($name, ['list_pages', 'read_page', 'create_page', 'update_page'], true)) {
				throw new InvalidToolArgumentException('Unknown tool: ' . $name);
			}
			$collectiveId = self::int($arguments, 'collectiveId');
			$this->collective($userId, $collectiveId);
			try {
				return match ($name) {
					'list_pages' => $this->listPages($userId, $collectiveId, $arguments, $zone),
					'read_page' => $this->readPage($userId, $collectiveId, self::int($arguments, 'pageId'), $zone),
					'create_page' => $this->createPage($userId, $collectiveId, $arguments, $zone),
					'update_page' => $this->updatePage($userId, $collectiveId, $arguments, $zone),
				};
			} catch (NotPermittedException) {
				throw new InvalidToolArgumentException('Not permitted: collective ' . $collectiveId);
			}
		} catch (MissingDependencyException) {
			throw new InvalidToolArgumentException('Collectives needs the Teams app (circles), which is not enabled');
		}
	}

	private function listCollectives(string $userId): ToolResult {
		return ToolResult::list(array_values(array_map(static fn (Collective $collective): array => [
			'id' => $collective->getId(),
			'name' => $collective->getName(),
			'emoji' => $collective->getEmoji() ?: null,
			'canEdit' => $collective->canEdit(),
		], $this->collectives->getCollectives($userId))));
	}

	/**
	 * The collective, if the user is a member. Collectives answers a collective the user is not in
	 * as not found too, so the provider names the collective rather than whatever was missing.
	 */
	private function collective(string $userId, int $id): Collective {
		foreach ($this->collectives->getCollectives($userId) as $collective) {
			if ($collective->getId() === $id) {
				return $collective;
			}
		}
		throw new InvalidToolArgumentException('Not found: collective ' . $id);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listPages(string $userId, int $collectiveId, array $arguments, \DateTimeZone $zone): ToolResult {
		$query = $arguments['query'] ?? null;
		if ($query !== null && (!is_string($query) || trim($query) === '')) {
			throw new InvalidToolArgumentException('query must be a non-empty string');
		}
		$pages = $query === null ? $this->pages->findAll($collectiveId, $userId) : $this->pages->findByString($collectiveId, $query, $userId);
		return ToolResult::list(array_values(array_map(static fn (PageInfo $page): array => self::fields($page, $zone), $pages)));
	}

	private function readPage(string $userId, int $collectiveId, int $pageId, \DateTimeZone $zone): ToolResult {
		$file = $this->file($userId, $collectiveId, $pageId);
		if ($file->getSize() > self::MAX_BYTES) {
			throw new InvalidToolArgumentException('Page too large to read: ' . $pageId);
		}
		$page = $this->page(fn () => $this->pages->find($collectiveId, $pageId, $userId), $pageId);
		$content = self::boundedContent($file);
		if ($content === null) {
			throw new InvalidToolArgumentException('Page too large to read: ' . $pageId);
		}
		return ToolResult::data(self::fields($page, $zone) + ['etag' => $file->getEtag(), 'content' => $content]);
	}

	/**
	 * The file's content, or null if it is larger than MAX_BYTES. It reads through a stream and
	 * stops one byte past the cap, so a stale size in the file cache cannot make it load a larger
	 * file whole.
	 */
	private static function boundedContent(File $file): ?string {
		$handle = $file->fopen('rb');
		if ($handle === false) {
			throw new GenericFileException('Cannot open the page file');
		}
		try {
			$content = stream_get_contents($handle, self::MAX_BYTES + 1);
		} finally {
			fclose($handle);
		}
		if ($content === false) {
			throw new GenericFileException('Cannot read the page file');
		}
		return strlen($content) > self::MAX_BYTES ? null : $content;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function createPage(string $userId, int $collectiveId, array $arguments, \DateTimeZone $zone): ToolResult {
		$title = $arguments['title'] ?? null;
		if (!is_string($title) || trim($title) === '') {
			throw new InvalidToolArgumentException($title === null ? 'Missing required argument: title' : 'title must not be empty');
		}
		$content = self::content($arguments, false);
		$this->pages->verifyEditPermissions($collectiveId, $userId);
		// create() needs a real parent page for the subpage order, as the web interface passes:
		// by default the landing page, the one page with parentId 0.
		$parentId = isset($arguments['parentId']) ? self::int($arguments, 'parentId') : $this->landingPageId($userId, $collectiveId);
		// create() also places the page first in its parent's subpage order, as the web interface does.
		$page = $this->page(fn () => $this->pages->create($collectiveId, $parentId, trim($title), null, $userId), $parentId);
		if ($content !== null && $content !== '') {
			$this->file($userId, $collectiveId, $page->getId())->putContent($content);
			$page = $this->pages->touch($collectiveId, $page->getId(), $userId);
		}
		return ToolResult::data(self::fields($page, $zone) + ['etag' => $this->file($userId, $collectiveId, $page->getId())->getEtag()]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function updatePage(string $userId, int $collectiveId, array $arguments, \DateTimeZone $zone): ToolResult {
		$pageId = self::int($arguments, 'pageId');
		$etag = $arguments['etag'] ?? null;
		if (!is_string($etag) || $etag === '') {
			throw new InvalidToolArgumentException('Missing required argument: etag');
		}
		$content = self::content($arguments, true);
		$this->pages->verifyEditPermissions($collectiveId, $userId);
		$file = $this->file($userId, $collectiveId, $pageId);
		if ($file->getEtag() !== $etag) {
			return ToolResult::error('Page changed since it was read: ' . $pageId);
		}
		$file->putContent($content);
		// As a save in the web editor: the user becomes the last editor, and members are notified.
		$page = $this->pages->touch($collectiveId, $pageId, $userId);
		return ToolResult::data(self::fields($page, $zone) + ['etag' => $this->file($userId, $collectiveId, $pageId)->getEtag()]);
	}

	private function landingPageId(string $userId, int $collectiveId): int {
		foreach ($this->pages->findAll($collectiveId, $userId) as $page) {
			if ($page->getParentId() === 0) {
				return $page->getId();
			}
		}
		throw new InvalidToolArgumentException('Not found: landing page of collective ' . $collectiveId);
	}

	private function file(string $userId, int $collectiveId, int $pageId): File {
		return $this->page(fn () => $this->pages->getPageFile($collectiveId, $pageId, $userId), $pageId);
	}

	/**
	 * Runs a page lookup, naming the page when Collectives reports it missing.
	 *
	 * @template T
	 * @param \Closure(): T $lookup
	 * @return T
	 */
	private function page(\Closure $lookup, int $pageId): mixed {
		try {
			return $lookup();
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: page ' . $pageId);
		}
	}

	/**
	 * @return array{id: int, title: string, parentId: int, emoji: ?string, lastUser: ?string, modified: string, size: int}
	 */
	private static function fields(PageInfo $page, \DateTimeZone $zone): array {
		return [
			'id' => $page->getId(),
			'title' => $page->getTitle(),
			'parentId' => $page->getParentId(),
			'emoji' => $page->getEmoji() ?: null,
			'lastUser' => $page->getLastUserDisplayName() ?: $page->getLastUserId(),
			'modified' => (new \DateTimeImmutable('@' . $page->getTimestamp()))->setTimezone($zone)->format('c'),
			'size' => $page->getSize(),
		];
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function content(array $arguments, bool $required): ?string {
		$content = $arguments['content'] ?? null;
		if ($content === null) {
			if ($required) {
				throw new InvalidToolArgumentException('Missing required argument: content');
			}
			return null;
		}
		if (!is_string($content)) {
			throw new InvalidToolArgumentException('content must be a string');
		}
		return $content;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function int(array $arguments, string $key): int {
		$value = $arguments[$key] ?? null;
		if (!is_int($value) || $value < 1) {
			throw new InvalidToolArgumentException($value === null ? 'Missing required argument: ' . $key : $key . ' must be a positive integer');
		}
		return $value;
	}
}
