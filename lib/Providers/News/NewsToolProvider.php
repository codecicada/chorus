<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\News;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\News\Db\Feed;
use OCA\News\Db\Filter;
use OCA\News\Db\Folder;
use OCA\News\Db\Item;
use OCA\News\Db\ListType;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FilterService;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\ItemServiceV2;
use OCP\IDateTimeZone;
use OCP\Security\IRemoteHostValidator;

/**
 * Feeds and items from the News app, and the user's feeds and folders themselves.
 *
 * News has no OCP API, so this calls the app's internal OCA\News\Service\ItemServiceV2,
 * FeedServiceV2, FolderServiceV2 and FilterService (written against News 29.0.0). They take the
 * user id and find only that user's feeds, folders, items and filters, as News's own API
 * controllers rely on. Chorus
 * builds this provider only for users with News enabled, so these classes are always there when
 * it runs.
 *
 * News's API takes a folder id on subscribe and move without checking whose folder it is; this
 * provider checks it. Deleting a feed deletes its items, and deleting a folder its feeds, through
 * News's database (ON DELETE CASCADE).
 *
 * News fetches feeds through Nextcloud's HTTP client, which refuses local hosts unless the admin
 * sets allow_local_remote_servers. news_add_feed also checks the address's host with
 * IRemoteHostValidator before it calls News, so a local host is refused without News being asked
 * to fetch it. This checks the host as written; DNS answers and redirects are left to that
 * client.
 *
 * A feed's filter is saved and removed as News's API does (FeedApiController::saveFilter and
 * deleteFilter): then clearAndReapplyFilter flags the feed's matching items and marks the unread
 * ones read. Removing the filter clears the flags but marks nothing unread.
 */
class NewsToolProvider implements IToolProvider {
	private const EXCERPT_LENGTH = 300;
	/** news_read_item cuts the body to this many characters. */
	private const MAX_BODY = 200000;
	private const BLOCK_TAGS = '/<\/?(p|br|div|li|ul|ol|h[1-6]|tr|td|th|blockquote|pre|hr|figure|figcaption)\b[^>]*>/i';

	public function __construct(
		private ItemServiceV2 $items,
		private FeedServiceV2 $feeds,
		private FolderServiceV2 $folders,
		private FilterService $filters,
		private IDateTimeZone $dateTimeZone,
		private IRemoteHostValidator $remoteHosts,
	) {
	}

	public function getTools(ToolContext $context): array {
		$id = static fn (string $what): array => ['type' => 'integer', 'minimum' => 1, 'description' => $what];
		$itemIds = ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 200, 'description' => 'Item ids from news_list_items.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];
		$text = static fn (string $what): array => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => $what];
		$keywords = static fn (string $what): array => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $what . ' Keywords cannot hold a comma. Default: none.'];

		return [
			new ToolDefinition(
				'list_feeds', 'List feeds',
				'List the user\'s News folders and feeds with their unread counts, and the newest item id.',
				$object([], []),
				readOnly: true,
				untrusted: ['feeds[].title', 'feeds[].link', 'feeds[].lastUpdateError'],
			),
			new ToolDefinition(
				'list_items', 'List items',
				'List news items, newest first, with a plain-text excerpt. By default only unread items from every feed.',
				$object([
					'feedId' => $id('Only items of this feed, from news_list_feeds.'),
					'folderId' => $id('Only items of the feeds in this folder, from news_list_feeds.'),
					'unreadOnly' => ['type' => 'boolean', 'description' => 'Only unread items. Default true.'],
					'starred' => ['type' => 'boolean', 'description' => 'Only starred items, read or not, from every feed.'],
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'At most this many items. Default 50.'],
					'before' => $id('Only items older than this item id, for example the last id of the previous page.'),
				], []),
				readOnly: true,
				untrusted: ['items[].title', 'items[].url', 'items[].author', 'items[].excerpt'],
				loggedArguments: ['feedId', 'folderId'],
			),
			new ToolDefinition(
				'read_item', 'Read an item', 'Read one news item, with its body as plain text, cut to ' . self::MAX_BODY . ' characters; truncated says when.',
				$object(['id' => $id('Item id from news_list_items.')], ['id']),
				readOnly: true,
				untrusted: ['title', 'url', 'author', 'excerpt', 'body'],
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'mark_read', 'Mark items read',
				'Mark the given items read. news_mark_unread undoes it. To mark a feed, a folder or everything read, use news_mark_all_read.',
				// itemIds is checked in markRead, so a call with feedId, folderId or all gets pointed to mark_all_read.
				$object(['itemIds' => $itemIds], []),
				destructive: false,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['itemIds'],
			),
			new ToolDefinition(
				'mark_all_read', 'Mark a feed, a folder or everything read',
				'Mark every item of a feed, of a folder or of all feeds read, up to newestItemId, by default the newest item now. Which items were unread is lost: this cannot be undone.',
				$object([
					'feedId' => $id('A feed id from news_list_feeds.'),
					'folderId' => $id('A folder id from news_list_feeds.'),
					'all' => ['type' => 'boolean', 'description' => 'true to mark every feed read.'],
					'newestItemId' => $id('Leave newer items unread, for example the newestItemId of news_list_feeds.'),
				], []),
				destructive: true,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['feedId', 'folderId', 'all'],
			),
			new ToolDefinition(
				'mark_unread', 'Mark items unread', 'Mark the given items unread.',
				$object(['itemIds' => $itemIds], ['itemIds']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['itemIds'],
			),
			new ToolDefinition(
				'set_starred', 'Star or unstar items', 'Star or unstar the given items.',
				$object(['itemIds' => $itemIds, 'starred' => ['type' => 'boolean', 'description' => 'true to star, false to unstar.']], ['itemIds', 'starred']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['itemIds'],
			),
			new ToolDefinition(
				'add_feed', 'Add a feed',
				'Subscribe to a feed by its address (RSS or Atom; a web page that links to its feed also works) and load its items. Returns the feed as news_list_feeds lists it. As in News, feeds the user deleted more than 10 minutes ago are purged first.',
				$object([
					'url' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2048, 'description' => 'The feed\'s http or https address.'],
					'folderId' => $id('Put the feed in this folder, from news_list_feeds. Default: no folder.'),
				], ['url']),
				destructive: false,
				openWorld: true,
				untrusted: ['title', 'link', 'lastUpdateError'],
				loggedArguments: ['folderId'],
			),
			new ToolDefinition(
				'rename_feed', 'Rename a feed', 'Give a feed another title.',
				$object(['feedId' => $id('A feed id from news_list_feeds.'), 'title' => $text('The new title.')], ['feedId', 'title']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				untrusted: ['link', 'lastUpdateError'],
				loggedArguments: ['feedId'],
			),
			new ToolDefinition(
				'move_feed', 'Move a feed', 'Move a feed into a folder, or out of its folder with folderId null.',
				$object([
					'feedId' => $id('A feed id from news_list_feeds.'),
					'folderId' => ['type' => ['integer', 'null'], 'minimum' => 1, 'description' => 'A folder id from news_list_feeds, or null for no folder.'],
				], ['feedId', 'folderId']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				untrusted: ['title', 'link', 'lastUpdateError'],
				loggedArguments: ['feedId', 'folderId'],
			),
			new ToolDefinition(
				'delete_feed', 'Delete a feed',
				'Unsubscribe from a feed and delete it with all its items, starred ones too. This cannot be undone.',
				$object(['feedId' => $id('A feed id from news_list_feeds.')], ['feedId']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['feedId'],
			),
			new ToolDefinition(
				'get_feed_filter', 'Read a feed\'s filter',
				'Read the keywords that hide a feed\'s items: items whose title, body or URL holds one are marked read as they arrive. Empty lists when the feed has no filter.',
				$object(['feedId' => $id('A feed id from news_list_feeds.')], ['feedId']),
				readOnly: true,
				loggedArguments: ['feedId'],
			),
			new ToolDefinition(
				'set_feed_filter', 'Set a feed\'s filter',
				'Replace a feed\'s filter: News marks read the feed\'s unread items whose title, body or URL holds a keyword, now and as new items arrive. With no keywords, remove the filter. Removing it does not mark those items unread again. Returns the filter and marked, how many items it marked read.',
				$object([
					'feedId' => $id('A feed id from news_list_feeds.'),
					'titleKeywords' => $keywords('Hide items whose title holds one of these.'),
					'bodyKeywords' => $keywords('Hide items whose body holds one of these.'),
					'urlKeywords' => $keywords('Hide items whose address holds one of these.'),
				], ['feedId']),
				destructive: true,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['feedId'],
			),
			new ToolDefinition(
				'create_folder', 'Create a folder', 'Create a folder for feeds.',
				$object(['name' => $text('The folder\'s name.')], ['name']),
				destructive: false,
				openWorld: false,
			),
			new ToolDefinition(
				'rename_folder', 'Rename a folder', 'Give a folder another name.',
				$object(['folderId' => $id('A folder id from news_list_feeds.'), 'name' => $text('The new name.')], ['folderId', 'name']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				loggedArguments: ['folderId'],
			),
			new ToolDefinition(
				'delete_folder', 'Delete a folder',
				'Delete a folder with every feed in it and all their items, starred ones too. Move feeds out first to keep them. This cannot be undone.',
				$object(['folderId' => $id('A folder id from news_list_feeds.')], ['folderId']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['folderId'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		// Publication times are shown in the user's time zone.
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		return match ($name) {
			'list_feeds' => $this->listFeeds($userId),
			'list_items' => $this->listItems($userId, $arguments, $zone),
			'read_item' => ToolResult::data(self::fields($this->find($userId, self::int($arguments, 'id')), $zone, true)),
			'mark_read' => $this->markRead($userId, $arguments),
			'mark_all_read' => $this->markAllRead($userId, $arguments),
			'mark_unread' => $this->changeItems($userId, $arguments, fn (int $id) => $this->items->read($userId, $id, false)),
			'set_starred' => $this->setStarred($userId, $arguments),
			'add_feed' => $this->addFeed($userId, $arguments),
			'rename_feed' => $this->renameFeed($userId, $arguments),
			'move_feed' => $this->moveFeed($userId, $arguments),
			'delete_feed' => $this->deleteFeed($userId, self::int($arguments, 'feedId')),
			'get_feed_filter' => $this->getFeedFilter($userId, self::int($arguments, 'feedId')),
			'set_feed_filter' => $this->setFeedFilter($userId, $arguments),
			'create_folder' => ToolResult::data(self::folderFields($this->folders->create($userId, self::name($arguments, 'name')))),
			'rename_folder' => $this->renameFolder($userId, $arguments),
			'delete_folder' => $this->deleteFolder($userId, self::int($arguments, 'folderId')),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	private function listFeeds(string $userId): ToolResult {
		return ToolResult::data([
			'folders' => array_map(self::folderFields(...), $this->folders->findAllForUser($userId)),
			'feeds' => array_map(self::feedFields(...), $this->feeds->findAllForUser($userId)),
			'newestItemId' => $this->newest($userId),
		]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listItems(string $userId, array $arguments, \DateTimeZone $zone): ToolResult {
		$feedId = isset($arguments['feedId']) ? self::int($arguments, 'feedId') : null;
		$folderId = isset($arguments['folderId']) ? self::int($arguments, 'folderId') : null;
		$starred = self::bool($arguments, 'starred') ?? false;
		$unreadOnly = self::bool($arguments, 'unreadOnly') ?? true;
		$limit = $arguments['limit'] ?? 50;
		if (!is_int($limit) || $limit < 1 || $limit > 200) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to 200');
		}
		// News pages by item id: the offset is the last id seen, newest first.
		$before = isset($arguments['before']) ? self::int($arguments, 'before') : 0;
		if ($starred && ($feedId !== null || $folderId !== null)) {
			throw new InvalidToolArgumentException('starred cannot be combined with feedId or folderId');
		}
		if ($feedId !== null && $folderId !== null) {
			throw new InvalidToolArgumentException('Give feedId or folderId, not both');
		}

		$items = match (true) {
			$feedId !== null => $this->items->findAllInFeedWithFilters($userId, $feedId, $limit, $before, $unreadOnly, false),
			$folderId !== null => $this->items->findAllInFolderWithFilters($userId, $folderId, $limit, $before, $unreadOnly, false),
			default => $this->items->findAllWithFilters($userId, $starred ? ListType::STARRED : ($unreadOnly ? ListType::UNREAD : ListType::ALL_ITEMS), $limit, $before, false),
		};
		return ToolResult::list(array_values(array_map(static fn (Item $item): array => self::fields($item, $zone, false), $items)));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function markRead(string $userId, array $arguments): ToolResult {
		if (isset($arguments['feedId']) || isset($arguments['folderId']) || isset($arguments['all'])) {
			throw new InvalidToolArgumentException('Use news_mark_all_read to mark a feed, a folder or everything read');
		}
		return $this->changeItems($userId, $arguments, fn (int $id) => $this->items->read($userId, $id, true));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function markAllRead(string $userId, array $arguments): ToolResult {
		$all = self::bool($arguments, 'all') === true;
		$targets = (int)isset($arguments['feedId']) + (int)isset($arguments['folderId']) + (int)$all;
		if ($targets !== 1 || isset($arguments['itemIds'])) {
			throw new InvalidToolArgumentException('Give exactly one of feedId, folderId or all');
		}

		// As News's API: only items up to a ceiling, so items the client has not seen stay unread.
		$ceiling = isset($arguments['newestItemId']) ? self::int($arguments, 'newestItemId') : $this->newest($userId);
		if ($ceiling === null) {
			return ToolResult::data(['marked' => 0]);
		}
		if (isset($arguments['feedId'])) {
			$feedId = self::int($arguments, 'feedId');
			try {
				return ToolResult::data(['marked' => $this->feeds->read($userId, $feedId, $ceiling)]);
			} catch (ServiceNotFoundException) {
				throw new InvalidToolArgumentException('Not found: feed ' . $feedId);
			}
		}
		if (isset($arguments['folderId'])) {
			$folderId = self::int($arguments, 'folderId');
			try {
				return ToolResult::data(['marked' => $this->folders->read($userId, $folderId, $ceiling)]);
			} catch (ServiceNotFoundException) {
				throw new InvalidToolArgumentException('Not found: folder ' . $folderId);
			}
		}
		return ToolResult::data(['marked' => $this->items->readAll($userId, $ceiling)]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function setStarred(string $userId, array $arguments): ToolResult {
		$starred = self::bool($arguments, 'starred');
		if ($starred === null) {
			throw new InvalidToolArgumentException('Missing required argument: starred');
		}
		return $this->changeItems($userId, $arguments, fn (int $id) => $this->items->star($userId, $id, $starred));
	}

	/**
	 * Subscribes as News's API does: purge feeds deleted in the web interface more than 10 minutes
	 * ago (a pending one would block the address), create the feed, then fetch its items.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function addFeed(string $userId, array $arguments): ToolResult {
		$url = $arguments['url'] ?? null;
		if (!is_string($url)) {
			throw new InvalidToolArgumentException($url === null ? 'Missing required argument: url' : 'url must be a string');
		}
		$url = trim($url);
		if (!preg_match('#^https?://[^/\s]#i', $url)) {
			throw new InvalidToolArgumentException('url must be an http or https URL');
		}
		$host = self::host($url);
		if ($host === null || !$this->remoteHosts->isValid($host)) {
			throw new InvalidToolArgumentException('No feed found at ' . $url);
		}
		$folderId = isset($arguments['folderId']) ? $this->folderOf($userId, self::int($arguments, 'folderId')) : null;

		$this->feeds->purgeDeleted($userId, time() - 600);
		try {
			$feed = $this->feeds->create($userId, $url, $folderId);
		} catch (ServiceConflictException) {
			throw new InvalidToolArgumentException('Feed already exists: ' . $url);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('No feed found at ' . $url);
		}
		$this->feeds->fetch($feed);
		return $this->feedResult($userId, $feed->getId());
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function renameFeed(string $userId, array $arguments): ToolResult {
		$feedId = self::int($arguments, 'feedId');
		$title = self::name($arguments, 'title');
		$feed = $this->findFeed($userId, $feedId);
		$this->feeds->update($userId, $feed->setTitle($title));
		return $this->feedResult($userId, $feedId);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function moveFeed(string $userId, array $arguments): ToolResult {
		$feedId = self::int($arguments, 'feedId');
		if (!array_key_exists('folderId', $arguments)) {
			throw new InvalidToolArgumentException('Missing required argument: folderId');
		}
		$folderId = $arguments['folderId'] === null ? null : $this->folderOf($userId, self::int($arguments, 'folderId'));
		$feed = $this->findFeed($userId, $feedId);
		$this->feeds->update($userId, $feed->setFolderId($folderId));
		return $this->feedResult($userId, $feedId);
	}

	private function deleteFeed(string $userId, int $feedId): ToolResult {
		try {
			$this->feeds->delete($userId, $feedId);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: feed ' . $feedId);
		}
		return ToolResult::data(['deleted' => $feedId]);
	}

	private function getFeedFilter(string $userId, int $feedId): ToolResult {
		$this->findFeed($userId, $feedId);
		return ToolResult::data(self::filterFields($feedId, $this->filters->findByFeedId($userId, $feedId)));
	}

	/**
	 * Saves or removes the filter as News's API does, then reapplies it to the feed's items.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function setFeedFilter(string $userId, array $arguments): ToolResult {
		$feedId = self::int($arguments, 'feedId');
		$fields = [];
		foreach (['titleKeywords', 'bodyKeywords', 'urlKeywords'] as $key) {
			$fields[$key] = self::keywords($arguments, $key);
		}
		$this->findFeed($userId, $feedId);
		try {
			$keywords = $this->filters->sanitizeAndValidateFilterKeywords($fields['titleKeywords'], $fields['bodyKeywords'], $fields['urlKeywords']);
		} catch (ServiceValidationException $e) {
			throw new InvalidToolArgumentException($e->getMessage());
		}

		$filter = $this->filters->findByFeedId($userId, $feedId);
		if (implode('', $keywords) === '') {
			if ($filter !== null && $filter->getId() !== null) {
				$this->filters->delete($userId, $filter->getId());
			}
			$filter = null;
		} else {
			$filter ??= (new Filter())->setFeedId($feedId);
			$filter->setTitleKeywords($keywords['titleKeywords'])->setBodyKeywords($keywords['bodyKeywords'])->setUrlKeywords($keywords['urlKeywords']);
			$filter = $filter->getId() === null ? $this->filters->insert($filter) : $this->filters->update($userId, $filter);
		}
		$marked = $this->filters->clearAndReapplyFilter($userId, $feedId);
		return ToolResult::data(self::filterFields($feedId, $filter) + ['marked' => $marked]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function renameFolder(string $userId, array $arguments): ToolResult {
		$folderId = self::int($arguments, 'folderId');
		$name = self::name($arguments, 'name');
		try {
			return ToolResult::data(self::folderFields($this->folders->rename($userId, $folderId, $name)));
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: folder ' . $folderId);
		}
	}

	private function deleteFolder(string $userId, int $folderId): ToolResult {
		try {
			$this->folders->delete($userId, $folderId);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: folder ' . $folderId);
		}
		return ToolResult::data(['deleted' => $folderId]);
	}

	/**
	 * The folder id, once it is known to be one of the user's folders.
	 */
	private function folderOf(string $userId, int $folderId): int {
		try {
			$this->folders->find($userId, $folderId);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: folder ' . $folderId);
		}
		return $folderId;
	}

	private function findFeed(string $userId, int $feedId): Feed {
		try {
			return $this->feeds->find($userId, $feedId);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: feed ' . $feedId);
		}
	}

	/**
	 * The feed as news_list_feeds lists it: only News's list query counts unread items.
	 */
	private function feedResult(string $userId, int $feedId): ToolResult {
		foreach ($this->feeds->findAllForUser($userId) as $feed) {
			if ($feed->getId() === $feedId) {
				return ToolResult::data(self::feedFields($feed));
			}
		}
		throw new InvalidToolArgumentException('Not found: feed ' . $feedId);
	}

	/**
	 * Applies $change to every item of itemIds, after checking that every one is the user's, so an
	 * unknown id changes nothing.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function changeItems(string $userId, array $arguments, callable $change): ToolResult {
		$ids = $arguments['itemIds'] ?? null;
		if (!is_array($ids) || $ids === []) {
			throw new InvalidToolArgumentException($ids === null ? 'Missing required argument: itemIds' : 'itemIds must be a list of item ids');
		}
		$ids = array_values(array_unique(array_map(static fn (mixed $id): int => is_int($id) && $id > 0 ? $id : throw new InvalidToolArgumentException('itemIds must be a list of item ids'), $ids)));
		foreach ($ids as $id) {
			$this->find($userId, $id);
		}
		foreach ($ids as $id) {
			$change($id);
		}
		return ToolResult::data(['marked' => count($ids)]);
	}

	private function find(string $userId, int $id): Item {
		try {
			return $this->items->find($userId, $id);
		} catch (ServiceNotFoundException) {
			throw new InvalidToolArgumentException('Not found: item ' . $id);
		}
	}

	private function newest(string $userId): ?int {
		try {
			return $this->items->newest($userId)->getId();
		} catch (ServiceNotFoundException) {
			return null;
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function feedFields(Feed $feed): array {
		return [
			'id' => $feed->getId(),
			'title' => (string)$feed->getTitle(),
			'url' => $feed->getUrl(),
			'link' => $feed->getLink(),
			'folderId' => $feed->getFolderId() ?: null,
			'unread' => $feed->getUnreadCount(),
			'lastUpdateError' => $feed->getLastUpdateError() ?: null,
		];
	}

	/**
	 * A filter with News's comma-separated keywords as lists; no filter has empty lists.
	 *
	 * @return array{feedId: int, titleKeywords: list<string>, bodyKeywords: list<string>, urlKeywords: list<string>}
	 */
	private static function filterFields(int $feedId, ?Filter $filter): array {
		$list = static fn (?string $keywords): array => array_values(array_filter(array_map('trim', explode(',', $keywords ?? '')), static fn (string $kw): bool => $kw !== ''));
		return [
			'feedId' => $feedId,
			'titleKeywords' => $list($filter?->getTitleKeywords()),
			'bodyKeywords' => $list($filter?->getBodyKeywords()),
			'urlKeywords' => $list($filter?->getUrlKeywords()),
		];
	}

	/**
	 * @return array{id: int, name: string}
	 */
	private static function folderFields(Folder $folder): array {
		return ['id' => $folder->getId(), 'name' => $folder->getName()];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function fields(Item $item, \DateTimeZone $zone, bool $withBody): array {
		$text = self::text($item->getBody() ?? '');
		$published = $item->getPubDate();
		$fields = [
			'id' => $item->getId(),
			'feedId' => $item->getFeedId(),
			'title' => (string)$item->getTitle(),
			'url' => $item->getUrl(),
			'author' => $item->getAuthor() ?: null,
			'published' => $published === null ? null : (new \DateTimeImmutable('@' . $published))->setTimezone($zone)->format('c'),
			'unread' => $item->isUnread(),
			'starred' => $item->isStarred(),
			'excerpt' => mb_substr($text, 0, self::EXCERPT_LENGTH),
		];
		if ($withBody) {
			$fields['body'] = mb_substr($text, 0, self::MAX_BODY);
			$fields['truncated'] = mb_strlen($text) > self::MAX_BODY;
		}
		return $fields;
	}

	/**
	 * An HTML body as plain text: block tags become spaces, other tags go, entities are decoded and
	 * runs of white space become one space.
	 */
	private static function text(string $html): string {
		$text = html_entity_decode(strip_tags((string)preg_replace(self::BLOCK_TAGS, ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return trim((string)preg_replace('/\s+/u', ' ', $text));
	}

	/**
	 * The host of an http(s) URL, without the brackets around an IPv6 address, or null when PHP
	 * finds no host in it.
	 */
	private static function host(string $url): ?string {
		$host = parse_url($url, PHP_URL_HOST);
		if (!is_string($host)) {
			return null;
		}
		if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
			$host = substr($host, 1, -1);
		}
		return $host === '' ? null : $host;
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

	/**
	 * A required title or name, trimmed.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private static function name(array $arguments, string $key): string {
		$value = $arguments[$key] ?? null;
		if (!is_string($value)) {
			throw new InvalidToolArgumentException($value === null ? 'Missing required argument: ' . $key : $key . ' must be a string');
		}
		$value = trim($value);
		if ($value === '') {
			throw new InvalidToolArgumentException($key . ' must not be empty');
		}
		return $value;
	}

	/**
	 * An optional list of keywords, joined for News, which splits keywords on commas.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private static function keywords(array $arguments, string $key): string {
		$value = $arguments[$key] ?? [];
		if (!is_array($value) || !array_is_list($value)) {
			throw new InvalidToolArgumentException($key . ' must be a list of keywords without commas');
		}
		foreach ($value as $keyword) {
			if (!is_string($keyword) || str_contains($keyword, ',')) {
				throw new InvalidToolArgumentException($key . ' must be a list of keywords without commas');
			}
		}
		return implode(',', $value);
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
}
