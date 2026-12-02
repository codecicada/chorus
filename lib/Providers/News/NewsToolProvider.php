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
use OCA\News\Db\Folder;
use OCA\News\Db\Item;
use OCA\News\Db\ListType;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\ItemServiceV2;
use OCP\IDateTimeZone;

/**
 * Feeds and items from the News app.
 *
 * News has no OCP API, so this calls the app's internal OCA\News\Service\ItemServiceV2,
 * FeedServiceV2 and FolderServiceV2 (written against News 29.0.0). They take the user id and
 * find only that user's feeds, folders and items, as News's own API controllers rely on. Chorus
 * builds this provider only for users with News enabled, so these classes are always there when
 * it runs.
 */
class NewsToolProvider implements IToolProvider {
	private const EXCERPT_LENGTH = 300;
	private const BLOCK_TAGS = '/<\/?(p|br|div|li|ul|ol|h[1-6]|tr|td|th|blockquote|pre|hr|figure|figcaption)\b[^>]*>/i';

	public function __construct(
		private ItemServiceV2 $items,
		private FeedServiceV2 $feeds,
		private FolderServiceV2 $folders,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$id = static fn (string $what): array => ['type' => 'integer', 'minimum' => 1, 'description' => $what];
		$itemIds = ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'maxItems' => 200, 'description' => 'Item ids from news_list_items.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_feeds', 'List feeds',
				'List the user\'s News folders and feeds with their unread counts, and the newest item id.',
				$object([], []),
				readOnly: true,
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
			),
			new ToolDefinition(
				'read_item', 'Read an item', 'Read one news item, with its whole body as plain text.',
				$object(['id' => $id('Item id from news_list_items.')], ['id']),
				readOnly: true,
			),
			new ToolDefinition(
				'mark_read', 'Mark items read',
				'Mark items read: the given items, or every item of a feed, of a folder or of all feeds. For a feed, a folder or all, only items up to newestItemId, by default the newest item now.',
				$object([
					'itemIds' => $itemIds,
					'feedId' => $id('A feed id from news_list_feeds.'),
					'folderId' => $id('A folder id from news_list_feeds.'),
					'all' => ['type' => 'boolean', 'description' => 'true to mark every feed read.'],
					'newestItemId' => $id('Leave newer items unread, for example the newestItemId of news_list_feeds.'),
				], []),
				idempotent: true,
			),
			new ToolDefinition(
				'mark_unread', 'Mark items unread', 'Mark the given items unread.',
				$object(['itemIds' => $itemIds], ['itemIds']),
				idempotent: true,
			),
			new ToolDefinition(
				'set_starred', 'Star or unstar items', 'Star or unstar the given items.',
				$object(['itemIds' => $itemIds, 'starred' => ['type' => 'boolean', 'description' => 'true to star, false to unstar.']], ['itemIds', 'starred']),
				idempotent: true,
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
			'mark_unread' => $this->changeItems($userId, $arguments, fn (int $id) => $this->items->read($userId, $id, false)),
			'set_starred' => $this->setStarred($userId, $arguments),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	private function listFeeds(string $userId): ToolResult {
		return ToolResult::data([
			'folders' => array_map(static fn (Folder $folder): array => ['id' => $folder->getId(), 'name' => $folder->getName()], $this->folders->findAllForUser($userId)),
			'feeds' => array_map(static fn (Feed $feed): array => [
				'id' => $feed->getId(),
				'title' => (string)$feed->getTitle(),
				'url' => $feed->getUrl(),
				'link' => $feed->getLink(),
				'folderId' => $feed->getFolderId() ?: null,
				'unread' => $feed->getUnreadCount(),
				'lastUpdateError' => $feed->getLastUpdateError() ?: null,
			], $this->feeds->findAllForUser($userId)),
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
		$all = self::bool($arguments, 'all') === true;
		$targets = (int)isset($arguments['itemIds']) + (int)isset($arguments['feedId']) + (int)isset($arguments['folderId']) + (int)$all;
		if ($targets !== 1) {
			throw new InvalidToolArgumentException('Give exactly one of itemIds, feedId, folderId or all');
		}
		if (isset($arguments['itemIds'])) {
			return $this->changeItems($userId, $arguments, fn (int $id) => $this->items->read($userId, $id, true));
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
			$fields['body'] = $text;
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
