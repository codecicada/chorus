<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\News;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\News\NewsToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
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
use OCP\IUser;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NewsToolProviderTest extends TestCase {
	private ItemServiceV2&MockObject $items;
	private FeedServiceV2&MockObject $feeds;
	private FolderServiceV2&MockObject $folders;
	private FilterService&MockObject $filters;
	/** @var list<string> hosts the validator was asked about */
	private array $checkedHosts = [];
	private NewsToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';

	protected function setUp(): void {
		$this->items = $this->createMock(ItemServiceV2::class);
		$this->feeds = $this->createMock(FeedServiceV2::class);
		$this->folders = $this->createMock(FolderServiceV2::class);
		$this->filters = $this->createMock(FilterService::class);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$remoteHosts = $this->createMock(IRemoteHostValidator::class);
		$remoteHosts->method('isValid')->willReturnCallback(function (string $host): bool {
			$this->checkedHosts[] = $host;
			return !in_array($host, ['localhost', '127.0.0.1', '::1', '10.0.0.5'], true);
		});
		$this->provider = new NewsToolProvider($this->items, $this->feeds, $this->folders, $this->filters, $zone, $remoteHosts);
	}

	private function item(int $id, string $title = 'Item', ?string $body = null, int $feedId = 1, bool $unread = true, bool $starred = false, ?int $pubDate = 1796119200): Item&MockObject {
		$item = $this->createMock(Item::class);
		$item->method('getId')->willReturn($id);
		$item->method('getFeedId')->willReturn($feedId);
		$item->method('getTitle')->willReturn($title);
		$item->method('getUrl')->willReturn('https://example.com/' . $id);
		$item->method('getAuthor')->willReturn('Ann');
		$item->method('getPubDate')->willReturn($pubDate);
		$item->method('getBody')->willReturn($body);
		$item->method('isUnread')->willReturn($unread);
		$item->method('isStarred')->willReturn($starred);
		return $item;
	}

	private function feed(int $id, string $title, ?int $folderId = null, int $unread = 0, ?string $error = null): Feed&MockObject {
		$feed = $this->createMock(Feed::class);
		$feed->method('getId')->willReturn($id);
		$feed->method('getTitle')->willReturn($title);
		$feed->method('getUrl')->willReturn('https://example.com/feed' . $id);
		$feed->method('getLink')->willReturn('https://example.com/');
		$feed->method('getFolderId')->willReturn($folderId);
		$feed->method('getUnreadCount')->willReturn($unread);
		$feed->method('getLastUpdateError')->willReturn($error);
		return $feed;
	}

	private function folder(int $id, string $name): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);
		$folder->method('getName')->willReturn($name);
		return $folder;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function call(string $tool, array $arguments = []): array {
		return $this->provider->callTool($tool, $arguments, $this->context)->toArray();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertRefused(string $message, string $tool, array $arguments): void {
		try {
			$result = $this->call($tool, $arguments);
			$this->assertTrue($result['isError'] ?? false, 'expected a refusal');
			$this->assertSame($message, $result['content'][0]['text']);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testPublishesSixteenToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
		}
		$this->assertSame([
			'list_feeds' => [true, false, false],
			'list_items' => [true, false, false],
			'read_item' => [true, false, false],
			'mark_read' => [false, false, true],
			'mark_all_read' => [false, true, true],
			'mark_unread' => [false, false, true],
			'set_starred' => [false, false, true],
			'add_feed' => [false, false, false],
			'rename_feed' => [false, false, true],
			'move_feed' => [false, false, true],
			'delete_feed' => [false, true, false],
			'get_feed_filter' => [true, false, false],
			'set_feed_filter' => [false, true, true],
			'create_folder' => [false, false, false],
			'rename_folder' => [false, false, true],
			'delete_folder' => [false, true, false],
		], $hints);
	}

	public function testAWriteGrantAllowsEveryToolButTheDeletesMarkAllReadAndSetFeedFilter(): void {
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertSame(!in_array($tool->name, ['mark_all_read', 'delete_feed', 'delete_folder', 'set_feed_filter'], true), Level::Write->allows(Level::forTool($tool)), $tool->name);
		}
	}

	public function testListFeedsWithFoldersAndNewestItem(): void {
		$this->folders->method('findAllForUser')->with('alice')->willReturn([$this->folder(3, 'Tech')]);
		$this->feeds->method('findAllForUser')->with('alice')->willReturn([
			$this->feed(1, 'Chorus smoke feed', unread: 2),
			$this->feed(2, 'Broken', 3, 0, 'timeout'),
		]);
		$this->items->method('newest')->with('alice')->willReturn($this->item(42));
		$this->assertSame([
			'folders' => [['id' => 3, 'name' => 'Tech']],
			'feeds' => [
				['id' => 1, 'title' => 'Chorus smoke feed', 'url' => 'https://example.com/feed1', 'link' => 'https://example.com/', 'folderId' => null, 'unread' => 2, 'lastUpdateError' => null],
				['id' => 2, 'title' => 'Broken', 'url' => 'https://example.com/feed2', 'link' => 'https://example.com/', 'folderId' => 3, 'unread' => 0, 'lastUpdateError' => 'timeout'],
			],
			'newestItemId' => 42,
		], $this->call('list_feeds')['structuredContent']);
	}

	public function testListFeedsWithoutItems(): void {
		$this->items->method('newest')->willThrowException(new ServiceNotFoundException());
		$this->assertSame(['folders' => [], 'feeds' => [], 'newestItemId' => null], $this->call('list_feeds')['structuredContent']);
	}

	public function testReadItemAsPlainTextInTheUsersZone(): void {
		$this->userZone = 'America/New_York';
		$this->items->method('find')->with('alice', 7)->willReturn($this->item(7, 'First item', "<p>Hello <b>world</b> &amp; you</p><p>Bye</p>", pubDate: 1796119200));
		$this->assertSame([
			'id' => 7, 'feedId' => 1, 'title' => 'First item', 'url' => 'https://example.com/7', 'author' => 'Ann',
			'published' => '2026-12-01T05:00:00-05:00', 'unread' => true, 'starred' => false,
			'excerpt' => 'Hello world & you Bye', 'body' => 'Hello world & you Bye', 'truncated' => false,
		], $this->call('read_item', ['id' => 7])['structuredContent']);
	}

	public function testReadItemCutsALongBody(): void {
		$this->items->method('find')->willReturn($this->item(7, body: str_repeat('é', 200050)));
		$item = $this->call('read_item', ['id' => 7])['structuredContent'];
		$this->assertSame(str_repeat('é', 200000), $item['body']);
		$this->assertTrue($item['truncated']);
	}

	public function testExcerptIsAtMost300Characters(): void {
		$this->items->method('findAllWithFilters')->willReturn([$this->item(1, body: str_repeat('word ', 200), pubDate: null)]);
		$item = $this->call('list_items')['structuredContent']['items'][0];
		$this->assertSame(300, mb_strlen($item['excerpt']));
		$this->assertNull($item['published']);
		$this->assertArrayNotHasKey('body', $item);
		$this->assertArrayNotHasKey('truncated', $item);
	}

	public function testUnknownItem(): void {
		$this->items->method('find')->willThrowException(new ServiceNotFoundException());
		$this->assertRefused('Not found: item 999999', 'read_item', ['id' => 999999]);
	}

	public function testListItemsDefaultsToUnreadNewestFirst(): void {
		$this->items->expects($this->once())->method('findAllWithFilters')->with('alice', ListType::UNREAD, 50, 0, false)->willReturn([$this->item(2), $this->item(1)]);
		$this->assertSame([2, 1], array_column($this->call('list_items')['structuredContent']['items'], 'id'));
	}

	public function testListAllItemsAndPageBack(): void {
		$this->items->expects($this->once())->method('findAllWithFilters')->with('alice', ListType::ALL_ITEMS, 10, 5, false)->willReturn([]);
		$this->assertSame(['items' => []], $this->call('list_items', ['unreadOnly' => false, 'before' => 5, 'limit' => 10])['structuredContent']);
	}

	public function testListItemsOfAFeedOrAFolder(): void {
		$this->items->expects($this->once())->method('findAllInFeedWithFilters')->with('alice', 1, 50, 0, true, false)->willReturn([$this->item(2)]);
		$this->items->expects($this->once())->method('findAllInFolderWithFilters')->with('alice', 3, 50, 0, false, false)->willReturn([]);
		$this->assertSame([2], array_column($this->call('list_items', ['feedId' => 1])['structuredContent']['items'], 'id'));
		$this->call('list_items', ['folderId' => 3, 'unreadOnly' => false]);
	}

	public function testListStarredItems(): void {
		$this->items->expects($this->once())->method('findAllWithFilters')->with('alice', ListType::STARRED, 50, 0, false)->willReturn([$this->item(4, starred: true, unread: false)]);
		$this->assertSame([4], array_column($this->call('list_items', ['starred' => true])['structuredContent']['items'], 'id'));
	}

	public function testListItemsRefusesConflictingFilters(): void {
		$this->assertRefused('starred cannot be combined with feedId or folderId', 'list_items', ['starred' => true, 'feedId' => 1]);
		$this->assertRefused('Give feedId or folderId, not both', 'list_items', ['feedId' => 1, 'folderId' => 3]);
		$this->assertRefused('limit must be an integer from 1 to 200', 'list_items', ['limit' => 500]);
	}

	public function testMarkItemsRead(): void {
		$this->items->method('find')->willReturnCallback(fn (string $user, int $id): Item => $this->item($id));
		$changed = [];
		$this->items->method('read')->willReturnCallback(function (string $user, int $id, bool $read) use (&$changed): Item {
			$changed[] = [$id, $read];
			return $this->item($id, unread: !$read);
		});
		$this->assertSame(['marked' => 2], $this->call('mark_read', ['itemIds' => [1, 2]])['structuredContent']);
		$this->assertSame(['marked' => 1], $this->call('mark_unread', ['itemIds' => [3]])['structuredContent']);
		$this->assertSame([[1, true], [2, true], [3, false]], $changed);
	}

	public function testAnUnknownItemAmongSeveralChangesNothing(): void {
		$this->items->method('find')->willReturnCallback(fn (string $user, int $id): Item => $id === 999999 ? throw new ServiceNotFoundException() : $this->item($id));
		$this->items->expects($this->never())->method('read');
		$this->items->expects($this->never())->method('star');
		$this->assertRefused('Not found: item 999999', 'mark_read', ['itemIds' => [5, 999999]]);
		$this->assertRefused('Not found: item 999999', 'set_starred', ['itemIds' => [5, 999999], 'starred' => true]);
	}

	public function testMarkAFeedAFolderOrAllRead(): void {
		$this->items->method('newest')->willReturn($this->item(42));
		$this->feeds->expects($this->once())->method('read')->with('alice', 1, 42)->willReturn(3);
		$this->folders->expects($this->once())->method('read')->with('alice', 3, 10)->willReturn(1);
		$this->items->expects($this->once())->method('readAll')->with('alice', 42)->willReturn(5);
		$this->assertSame(['marked' => 3], $this->call('mark_all_read', ['feedId' => 1])['structuredContent']);
		$this->assertSame(['marked' => 1], $this->call('mark_all_read', ['folderId' => 3, 'newestItemId' => 10])['structuredContent']);
		$this->assertSame(['marked' => 5], $this->call('mark_all_read', ['all' => true])['structuredContent']);
	}

	public function testMarkAllReadWithoutItems(): void {
		$this->items->method('newest')->willThrowException(new ServiceNotFoundException());
		$this->items->expects($this->never())->method('readAll');
		$this->assertSame(['marked' => 0], $this->call('mark_all_read', ['all' => true])['structuredContent']);
	}

	public function testMarkReadTakesOnlyItemIds(): void {
		$this->items->expects($this->never())->method('readAll');
		$this->feeds->expects($this->never())->method('read');
		$this->folders->expects($this->never())->method('read');
		$message = 'Use news_mark_all_read to mark a feed, a folder or everything read';
		$this->assertRefused($message, 'mark_read', ['all' => true]);
		$this->assertRefused($message, 'mark_read', ['feedId' => 1]);
		$this->assertRefused($message, 'mark_read', ['itemIds' => [1], 'folderId' => 3]);
		$this->assertRefused('Missing required argument: itemIds', 'mark_read', []);
	}

	public function testMarkAllReadNeedsExactlyOneTarget(): void {
		$message = 'Give exactly one of feedId, folderId or all';
		$this->assertRefused($message, 'mark_all_read', []);
		$this->assertRefused($message, 'mark_all_read', ['feedId' => 1, 'all' => true]);
		$this->assertRefused($message, 'mark_all_read', ['all' => false]);
		$this->assertRefused($message, 'mark_all_read', ['itemIds' => [1]]);
	}

	public function testUnknownFeedOrFolder(): void {
		$this->items->method('newest')->willReturn($this->item(42));
		$this->feeds->method('read')->willThrowException(new ServiceNotFoundException());
		$this->folders->method('read')->willThrowException(new ServiceNotFoundException());
		$this->assertRefused('Not found: feed 9', 'mark_all_read', ['feedId' => 9]);
		$this->assertRefused('Not found: folder 9', 'mark_all_read', ['folderId' => 9]);
	}

	public function testSetStarred(): void {
		$this->items->method('find')->willReturnCallback(fn (string $user, int $id): Item => $this->item($id));
		$this->items->expects($this->exactly(2))->method('star')->willReturnCallback(fn (string $user, int $id, bool $starred): Item => $this->item($id, starred: $starred));
		$this->assertSame(['marked' => 2], $this->call('set_starred', ['itemIds' => [1, 2], 'starred' => true])['structuredContent']);
		$this->assertRefused('Missing required argument: starred', 'set_starred', ['itemIds' => [1]]);
	}

	/**
	 * The feeds findAllForUser returns, by id, so a tool's result is the feed as list_feeds lists it.
	 */
	private function userFeeds(Feed ...$feeds): void {
		$this->feeds->method('findAllForUser')->with('alice')->willReturn($feeds);
	}

	public function testAddAFeedAsNewsApiDoes(): void {
		$created = $this->feed(7, 'Chorus smoke feed');
		$this->feeds->expects($this->once())->method('purgeDeleted')->with('alice', $this->greaterThan(time() - 700));
		$this->feeds->expects($this->once())->method('create')->with('alice', 'https://example.com/rss', null)->willReturn($created);
		$this->feeds->expects($this->once())->method('fetch')->with($created)->willReturn($created);
		$this->userFeeds($this->feed(1, 'Other'), $this->feed(7, 'Chorus smoke feed', unread: 2));
		$this->assertSame(
			['id' => 7, 'title' => 'Chorus smoke feed', 'url' => 'https://example.com/feed7', 'link' => 'https://example.com/', 'folderId' => null, 'unread' => 2, 'lastUpdateError' => null],
			$this->call('add_feed', ['url' => 'https://example.com/rss'])['structuredContent'],
		);
	}

	public function testAddAFeedIntoAFolder(): void {
		$created = $this->feed(7, 'Feed', 3);
		$this->folders->expects($this->once())->method('find')->with('alice', 3)->willReturn($this->folder(3, 'Tech'));
		$this->feeds->expects($this->once())->method('create')->with('alice', 'http://example.com/rss', 3)->willReturn($created);
		$this->feeds->method('fetch')->willReturn($created);
		$this->userFeeds($this->feed(7, 'Feed', 3));
		$this->assertSame(3, $this->call('add_feed', ['url' => 'http://example.com/rss', 'folderId' => 3])['structuredContent']['folderId']);
	}

	public function testAddAFeedTheUserHas(): void {
		$this->feeds->method('create')->willThrowException(new ServiceConflictException('Feed with this URL exists'));
		$this->assertRefused('Feed already exists: https://example.com/rss', 'add_feed', ['url' => 'https://example.com/rss']);
	}

	public function testAddAnAddressWithoutAFeed(): void {
		$this->feeds->method('create')->willThrowException(new ServiceNotFoundException('Failed to fetch feed'));
		$this->assertRefused('No feed found at https://example.com/', 'add_feed', ['url' => 'https://example.com/']);
	}

	public function testAddRefusesLocalHostsBeforeCallingNews(): void {
		$this->feeds->expects($this->never())->method('purgeDeleted');
		$this->feeds->expects($this->never())->method('create');
		$this->folders->expects($this->never())->method('find');
		foreach (['http://127.0.0.1/', 'https://localhost:8080/rss', 'http://[::1]/feed', 'http://user@10.0.0.5/rss'] as $url) {
			$this->assertRefused('No feed found at ' . $url, 'add_feed', ['url' => $url, 'folderId' => 3]);
		}
		$this->assertSame(['127.0.0.1', 'localhost', '::1', '10.0.0.5'], $this->checkedHosts);
	}

	public function testAddChecksTheHostOfTheAddress(): void {
		$this->feeds->method('create')->willReturn($this->feed(7, 'Feed'));
		$this->userFeeds($this->feed(7, 'Feed'));
		$this->call('add_feed', ['url' => 'https://Example.com:8443/rss?q=1']);
		$this->assertSame(['Example.com'], $this->checkedHosts);
	}

	public function testAddOnlyHttpAddresses(): void {
		$this->feeds->expects($this->never())->method('create');
		foreach (['file:///etc/passwd', 'ftp://example.com/rss', 'example.com/rss'] as $url) {
			$this->assertRefused('url must be an http or https URL', 'add_feed', ['url' => $url]);
		}
	}

	public function testAnUnknownFolderAddsAndMovesNothing(): void {
		$this->folders->method('find')->willThrowException(new ServiceNotFoundException('nope'));
		$this->feeds->expects($this->never())->method('create');
		$this->feeds->expects($this->never())->method('update');
		$this->assertRefused('Not found: folder 999999', 'add_feed', ['url' => 'https://example.com/rss', 'folderId' => 999999]);
		$this->assertRefused('Not found: folder 999999', 'move_feed', ['feedId' => 7, 'folderId' => 999999]);
	}

	public function testRenameAFeed(): void {
		$feed = $this->feed(7, 'Old');
		$feed->expects($this->once())->method('setTitle')->with('New')->willReturnSelf();
		$this->feeds->method('find')->with('alice', 7)->willReturn($feed);
		$this->feeds->expects($this->once())->method('update')->with('alice', $feed)->willReturn($feed);
		$this->userFeeds($this->feed(7, 'New'));
		$this->assertSame('New', $this->call('rename_feed', ['feedId' => 7, 'title' => ' New '])['structuredContent']['title']);
	}

	public function testMoveAFeedIntoAndOutOfAFolder(): void {
		$feed = $this->feed(7, 'Feed');
		$moves = [];
		$feed->method('setFolderId')->willReturnCallback(function (?int $id) use ($feed, &$moves): Feed {
			$moves[] = $id;
			return $feed;
		});
		$this->folders->method('find')->with('alice', 3)->willReturn($this->folder(3, 'Tech'));
		$this->feeds->method('find')->with('alice', 7)->willReturn($feed);
		$this->feeds->expects($this->exactly(2))->method('update')->willReturn($feed);
		$this->userFeeds($this->feed(7, 'Feed'));
		$this->call('move_feed', ['feedId' => 7, 'folderId' => 3]);
		$this->call('move_feed', ['feedId' => 7, 'folderId' => null]);
		$this->assertSame([3, null], $moves);
	}

	public function testMoveNeedsAFolderOrNull(): void {
		$this->assertRefused('Missing required argument: folderId', 'move_feed', ['feedId' => 7]);
	}

	public function testUnknownFeed(): void {
		$this->feeds->method('find')->willThrowException(new ServiceNotFoundException('nope'));
		$this->feeds->method('delete')->willThrowException(new ServiceNotFoundException('nope'));
		$this->assertRefused('Not found: feed 999999', 'rename_feed', ['feedId' => 999999, 'title' => 'New']);
		$this->assertRefused('Not found: feed 999999', 'move_feed', ['feedId' => 999999, 'folderId' => null]);
		$this->assertRefused('Not found: feed 999999', 'delete_feed', ['feedId' => 999999]);
	}

	public function testEmptyTitlesAndNames(): void {
		$this->feeds->expects($this->never())->method('update');
		$this->folders->expects($this->never())->method('create');
		$this->folders->expects($this->never())->method('rename');
		$this->assertRefused('title must not be empty', 'rename_feed', ['feedId' => 7, 'title' => '  ']);
		$this->assertRefused('name must not be empty', 'create_folder', ['name' => ' ']);
		$this->assertRefused('name must not be empty', 'rename_folder', ['folderId' => 3, 'name' => '']);
	}

	public function testCreateAndRenameAFolder(): void {
		$this->folders->expects($this->once())->method('create')->with('alice', 'Tech')->willReturn($this->folder(3, 'Tech'));
		$this->folders->expects($this->once())->method('rename')->with('alice', 3, 'Technology')->willReturn($this->folder(3, 'Technology'));
		$this->assertSame(['id' => 3, 'name' => 'Tech'], $this->call('create_folder', ['name' => 'Tech'])['structuredContent']);
		$this->assertSame(['id' => 3, 'name' => 'Technology'], $this->call('rename_folder', ['folderId' => 3, 'name' => 'Technology'])['structuredContent']);
	}

	public function testDeleteAFeedAndAFolder(): void {
		$this->feeds->expects($this->once())->method('delete')->with('alice', 7);
		$this->folders->expects($this->once())->method('delete')->with('alice', 3);
		$this->assertSame(['deleted' => 7], $this->call('delete_feed', ['feedId' => 7])['structuredContent']);
		$this->assertSame(['deleted' => 3], $this->call('delete_folder', ['folderId' => 3])['structuredContent']);
	}

	public function testUnknownFolder(): void {
		$this->folders->method('rename')->willThrowException(new ServiceNotFoundException('nope'));
		$this->folders->method('delete')->willThrowException(new ServiceNotFoundException('nope'));
		$this->assertRefused('Not found: folder 999999', 'rename_folder', ['folderId' => 999999, 'name' => 'X']);
		$this->assertRefused('Not found: folder 999999', 'delete_folder', ['folderId' => 999999]);
	}

	private function savedFilter(int $id, int $feedId, string $title = '', string $body = '', string $url = ''): Filter {
		$filter = (new Filter())->setFeedId($feedId)->setTitleKeywords($title)->setBodyKeywords($body)->setUrlKeywords($url);
		$filter->setId($id);
		return $filter;
	}

	/**
	 * News's own normalisation, for the mock: trim, drop empty keywords, join with ", ".
	 */
	private function normaliseLikeNews(): void {
		$this->filters->method('sanitizeAndValidateFilterKeywords')->willReturnCallback(static function (?string ...$fields): array {
			$clean = static fn (?string $field): string => implode(', ', array_values(array_filter(array_map('trim', explode(',', $field ?? '')), static fn (string $kw): bool => $kw !== '')));
			return ['titleKeywords' => $clean($fields[0]), 'bodyKeywords' => $clean($fields[1]), 'urlKeywords' => $clean($fields[2])];
		});
	}

	public function testGetAFeedFilterAsLists(): void {
		$this->feeds->expects($this->once())->method('find')->with('alice', 7)->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->with('alice', 7)->willReturn($this->savedFilter(5, 7, 'deal, sale', '', 'sponsored'));
		$this->assertSame(
			['feedId' => 7, 'titleKeywords' => ['deal', 'sale'], 'bodyKeywords' => [], 'urlKeywords' => ['sponsored']],
			$this->call('get_feed_filter', ['feedId' => 7])['structuredContent'],
		);
	}

	public function testAFeedWithoutAFilterHasEmptyLists(): void {
		$this->feeds->method('find')->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->willReturn(null);
		$this->assertSame(
			['feedId' => 7, 'titleKeywords' => [], 'bodyKeywords' => [], 'urlKeywords' => []],
			$this->call('get_feed_filter', ['feedId' => 7])['structuredContent'],
		);
	}

	public function testSetAFilterOnAFeedWithoutOne(): void {
		$this->feeds->method('find')->with('alice', 7)->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->willReturn(null);
		$this->normaliseLikeNews();
		$this->filters->expects($this->never())->method('update');
		$this->filters->expects($this->once())->method('insert')->with($this->callback(
			static fn (Filter $f): bool => $f->getFeedId() === 7 && $f->getTitleKeywords() === 'deal, sale' && $f->getBodyKeywords() === '' && $f->getUrlKeywords() === '',
		))->willReturnArgument(0);
		$this->filters->expects($this->once())->method('clearAndReapplyFilter')->with('alice', 7)->willReturn(1);
		$this->assertSame(
			['feedId' => 7, 'titleKeywords' => ['deal', 'sale'], 'bodyKeywords' => [], 'urlKeywords' => [], 'marked' => 1],
			$this->call('set_feed_filter', ['feedId' => 7, 'titleKeywords' => ['deal', ' sale ']])['structuredContent'],
		);
	}

	public function testSetReplacesTheWholeFilter(): void {
		$this->feeds->method('find')->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->willReturn($this->savedFilter(5, 7, 'deal', 'promo', ''));
		$this->normaliseLikeNews();
		$this->filters->expects($this->never())->method('insert');
		$this->filters->expects($this->once())->method('update')->with('alice', $this->callback(
			static fn (Filter $f): bool => $f->getId() === 5 && $f->getTitleKeywords() === '' && $f->getBodyKeywords() === '' && $f->getUrlKeywords() === 'sponsored',
		))->willReturnArgument(1);
		$this->filters->method('clearAndReapplyFilter')->willReturn(0);
		$this->assertSame(
			['feedId' => 7, 'titleKeywords' => [], 'bodyKeywords' => [], 'urlKeywords' => ['sponsored'], 'marked' => 0],
			$this->call('set_feed_filter', ['feedId' => 7, 'urlKeywords' => ['sponsored']])['structuredContent'],
		);
	}

	public function testSetWithNoKeywordsRemovesTheFilter(): void {
		$this->feeds->method('find')->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->willReturn($this->savedFilter(5, 7, 'deal'));
		$this->normaliseLikeNews();
		$this->filters->expects($this->never())->method('insert');
		$this->filters->expects($this->never())->method('update');
		$this->filters->expects($this->once())->method('delete')->with('alice', 5);
		$this->filters->expects($this->once())->method('clearAndReapplyFilter')->with('alice', 7)->willReturn(0);
		$this->assertSame(
			['feedId' => 7, 'titleKeywords' => [], 'bodyKeywords' => [], 'urlKeywords' => [], 'marked' => 0],
			$this->call('set_feed_filter', ['feedId' => 7, 'titleKeywords' => []])['structuredContent'],
		);
	}

	public function testAKeywordWithACommaChangesNothing(): void {
		$this->feeds->method('find')->willReturn($this->feed(7, 'Tech'));
		$this->filters->expects($this->never())->method('sanitizeAndValidateFilterKeywords');
		$this->filters->expects($this->never())->method('insert');
		$this->filters->expects($this->never())->method('clearAndReapplyFilter');
		$this->assertRefused('bodyKeywords must be a list of keywords without commas', 'set_feed_filter', ['feedId' => 7, 'bodyKeywords' => ['a, b']]);
		$this->assertRefused('titleKeywords must be a list of keywords without commas', 'set_feed_filter', ['feedId' => 7, 'titleKeywords' => 'deal']);
		$this->assertRefused('urlKeywords must be a list of keywords without commas', 'set_feed_filter', ['feedId' => 7, 'urlKeywords' => [3]]);
	}

	public function testNewsRefusesTooManyKeywords(): void {
		$this->feeds->method('find')->willReturn($this->feed(7, 'Tech'));
		$this->filters->method('findByFeedId')->willReturn(null);
		$this->filters->method('sanitizeAndValidateFilterKeywords')->willThrowException(new ServiceValidationException('titleKeywords exceeds max keyword count of 100'));
		$this->filters->expects($this->never())->method('insert');
		$this->filters->expects($this->never())->method('clearAndReapplyFilter');
		$this->assertRefused('titleKeywords exceeds max keyword count of 100', 'set_feed_filter', ['feedId' => 7, 'titleKeywords' => array_map(static fn (int $i): string => 'k' . $i, range(0, 100))]);
	}

	public function testAFilterOfAnUnknownFeed(): void {
		$this->feeds->method('find')->willThrowException(new ServiceNotFoundException('nope'));
		$this->filters->expects($this->never())->method('findByFeedId');
		$this->filters->expects($this->never())->method('clearAndReapplyFilter');
		$this->assertRefused('Not found: feed 999999', 'get_feed_filter', ['feedId' => 999999]);
		$this->assertRefused('Not found: feed 999999', 'set_feed_filter', ['feedId' => 999999, 'titleKeywords' => ['deal']]);
	}

	/**
	 * Requirements: Bundled tools mark text by other people, and Open-world hints of bundled tools (security-model).
	 */
	public function testMarksUntrustedFieldsAndOpenWorldTools(): void {
		$marks = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->openWorld || $tool->untrusted !== []) {
				$marks[$tool->name] = [$tool->openWorld, $tool->untrusted];
			}
		}
		$this->assertSame([
			'list_feeds' => [false, ['feeds[].title', 'feeds[].link', 'feeds[].lastUpdateError']],
			'list_items' => [false, ['items[].title', 'items[].url', 'items[].author', 'items[].excerpt']],
			'read_item' => [false, ['title', 'url', 'author', 'excerpt', 'body']],
			'add_feed' => [true, ['title', 'link', 'lastUpdateError']],
			'rename_feed' => [false, ['link', 'lastUpdateError']],
			'move_feed' => [false, ['title', 'link', 'lastUpdateError']],
		], $marks);
	}
}
