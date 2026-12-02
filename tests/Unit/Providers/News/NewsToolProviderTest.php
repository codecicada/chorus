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
use OCA\News\Db\Folder;
use OCA\News\Db\Item;
use OCA\News\Db\ListType;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\ItemServiceV2;
use OCP\IDateTimeZone;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NewsToolProviderTest extends TestCase {
	private ItemServiceV2&MockObject $items;
	private FeedServiceV2&MockObject $feeds;
	private FolderServiceV2&MockObject $folders;
	private NewsToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';

	protected function setUp(): void {
		$this->items = $this->createMock(ItemServiceV2::class);
		$this->feeds = $this->createMock(FeedServiceV2::class);
		$this->folders = $this->createMock(FolderServiceV2::class);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new NewsToolProvider($this->items, $this->feeds, $this->folders, $zone);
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

	public function testPublishesSixToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
		}
		$this->assertSame([
			'list_feeds' => [true, false, false],
			'list_items' => [true, false, false],
			'read_item' => [true, false, false],
			'mark_read' => [false, false, true],
			'mark_unread' => [false, false, true],
			'set_starred' => [false, false, true],
		], $hints);
	}

	public function testAWriteGrantAllowsEveryTool(): void {
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertTrue(Level::Write->allows(Level::forTool($tool)), $tool->name);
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
			'excerpt' => 'Hello world & you Bye', 'body' => 'Hello world & you Bye',
		], $this->call('read_item', ['id' => 7])['structuredContent']);
	}

	public function testExcerptIsAtMost300Characters(): void {
		$this->items->method('findAllWithFilters')->willReturn([$this->item(1, body: str_repeat('word ', 200), pubDate: null)]);
		$item = $this->call('list_items')['structuredContent']['items'][0];
		$this->assertSame(300, mb_strlen($item['excerpt']));
		$this->assertNull($item['published']);
		$this->assertArrayNotHasKey('body', $item);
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
		$this->assertSame(['marked' => 3], $this->call('mark_read', ['feedId' => 1])['structuredContent']);
		$this->assertSame(['marked' => 1], $this->call('mark_read', ['folderId' => 3, 'newestItemId' => 10])['structuredContent']);
		$this->assertSame(['marked' => 5], $this->call('mark_read', ['all' => true])['structuredContent']);
	}

	public function testMarkAllReadWithoutItems(): void {
		$this->items->method('newest')->willThrowException(new ServiceNotFoundException());
		$this->items->expects($this->never())->method('readAll');
		$this->assertSame(['marked' => 0], $this->call('mark_read', ['all' => true])['structuredContent']);
	}

	public function testMarkReadNeedsExactlyOneTarget(): void {
		$message = 'Give exactly one of itemIds, feedId, folderId or all';
		$this->assertRefused($message, 'mark_read', []);
		$this->assertRefused($message, 'mark_read', ['feedId' => 1, 'all' => true]);
		$this->assertRefused($message, 'mark_read', ['all' => false]);
	}

	public function testUnknownFeedOrFolder(): void {
		$this->items->method('newest')->willReturn($this->item(42));
		$this->feeds->method('read')->willThrowException(new ServiceNotFoundException());
		$this->folders->method('read')->willThrowException(new ServiceNotFoundException());
		$this->assertRefused('Not found: feed 9', 'mark_read', ['feedId' => 9]);
		$this->assertRefused('Not found: folder 9', 'mark_read', ['folderId' => 9]);
	}

	public function testSetStarred(): void {
		$this->items->method('find')->willReturnCallback(fn (string $user, int $id): Item => $this->item($id));
		$this->items->expects($this->exactly(2))->method('star')->willReturnCallback(fn (string $user, int $id, bool $starred): Item => $this->item($id, starred: $starred));
		$this->assertSame(['marked' => 2], $this->call('set_starred', ['itemIds' => [1, 2], 'starred' => true])['structuredContent']);
		$this->assertRefused('Missing required argument: starred', 'set_starred', ['itemIds' => [1]]);
	}
}
