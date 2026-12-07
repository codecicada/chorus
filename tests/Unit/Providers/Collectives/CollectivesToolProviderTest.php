<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Collectives;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Collectives\CollectivesToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Collectives\Db\Collective;
use OCA\Collectives\Model\PageInfo;
use OCA\Collectives\Service\CollectiveService;
use OCA\Collectives\Service\MissingDependencyException;
use OCA\Collectives\Service\NotFoundException;
use OCA\Collectives\Service\NotPermittedException;
use OCA\Collectives\Service\PageService;
use OCP\Files\File;
use OCP\IDateTimeZone;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CollectivesToolProviderTest extends TestCase {
	private const MODIFIED = 1796200000;

	private CollectiveService&MockObject $collectives;
	private PageService&MockObject $pages;
	private CollectivesToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';
	/** @var list<string> calls to the page service that change something, in order */
	private array $writes = [];

	protected function setUp(): void {
		$this->collectives = $this->createMock(CollectiveService::class);
		$this->collectives->method('getCollectives')->with('alice')->willReturn([
			$this->collective(3, 'Handbook', '📘', true),
			$this->collective(4, 'Board', null, false),
		]);
		$this->pages = $this->createMock(PageService::class);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new CollectivesToolProvider($this->collectives, $this->pages, $zone);
	}

	private function collective(int $id, string $name, ?string $emoji, bool $canEdit): Collective&MockObject {
		$collective = $this->createMock(Collective::class);
		$collective->method('getId')->willReturn($id);
		$collective->method('getName')->willReturn($name);
		$collective->method('getEmoji')->willReturn($emoji);
		$collective->method('canEdit')->willReturn($canEdit);
		return $collective;
	}

	private function page(int $id, string $title, int $parentId = 81, ?string $emoji = null, ?string $lastUser = 'Bob'): PageInfo&MockObject {
		$page = $this->createMock(PageInfo::class);
		$page->method('getId')->willReturn($id);
		$page->method('getTitle')->willReturn($title);
		$page->method('getParentId')->willReturn($parentId);
		$page->method('getEmoji')->willReturn($emoji);
		$page->method('getLastUserId')->willReturn($lastUser === null ? null : strtolower($lastUser));
		$page->method('getLastUserDisplayName')->willReturn($lastUser);
		$page->method('getTimestamp')->willReturn(self::MODIFIED);
		$page->method('getSize')->willReturn(12);
		return $page;
	}

	private function file(string $content, string $etag, ?int $cachedSize = null): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('fopen')->with('rb')->willReturnCallback(static function () use ($content) {
			$stream = fopen('php://memory', 'r+b');
			fwrite($stream, $content);
			rewind($stream);
			return $stream;
		});
		$file->method('getEtag')->willReturn($etag);
		$file->method('getSize')->willReturn($cachedSize ?? strlen($content));
		$file->method('putContent')->willReturnCallback(function (string $data): void {
			$this->writes[] = 'putContent:' . $data;
		});
		return $file;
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

	public function testPublishesFiveToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
		}
		$this->assertSame([
			'list_collectives' => [true, false, false],
			'list_pages' => [true, false, false],
			'read_page' => [true, false, false],
			'create_page' => [false, false, false],
			'update_page' => [false, true, true],
		], $hints);
	}

	public function testAWriteGrantCanCreateButNotReplace(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_collectives', 'list_pages', 'read_page', 'create_page'], $allowed);
	}

	public function testListCollectives(): void {
		$this->assertSame(['items' => [
			['id' => 3, 'name' => 'Handbook', 'emoji' => '📘', 'canEdit' => true],
			['id' => 4, 'name' => 'Board', 'emoji' => null, 'canEdit' => false],
		]], $this->call('list_collectives')['structuredContent']);
	}

	public function testListPagesInTheUsersZone(): void {
		$this->userZone = 'America/New_York';
		$this->pages->expects($this->once())->method('findAll')->with(3, 'alice')->willReturn([
			$this->page(81, 'Landing page', 0, null, null),
			$this->page(90, 'Onboarding', 81, '👋'),
		]);
		$this->assertSame(['items' => [
			['id' => 81, 'title' => 'Landing page', 'parentId' => 0, 'emoji' => null, 'lastUser' => null, 'modified' => '2026-12-02T03:26:40-05:00', 'size' => 12],
			['id' => 90, 'title' => 'Onboarding', 'parentId' => 81, 'emoji' => '👋', 'lastUser' => 'Bob', 'modified' => '2026-12-02T03:26:40-05:00', 'size' => 12],
		]], $this->call('list_pages', ['collectiveId' => 3])['structuredContent']);
	}

	public function testListPagesByTitle(): void {
		$this->pages->expects($this->never())->method('findAll');
		$this->pages->expects($this->once())->method('findByString')->with(3, 'onboard', 'alice')->willReturn([$this->page(90, 'Onboarding')]);
		$this->assertSame([90], array_column($this->call('list_pages', ['collectiveId' => 3, 'query' => 'onboard'])['structuredContent']['items'], 'id'));
	}

	public function testReadAPage(): void {
		$this->pages->method('getPageFile')->with(3, 90, 'alice')->willReturn($this->file("# Onboarding\n\nWelcome", 'e1'));
		$this->pages->method('find')->with(3, 90, 'alice')->willReturn($this->page(90, 'Onboarding'));
		$result = $this->call('read_page', ['collectiveId' => 3, 'pageId' => 90])['structuredContent'];
		$this->assertSame(['Onboarding', 'e1', "# Onboarding\n\nWelcome"], [$result['title'], $result['etag'], $result['content']]);
	}

	public function testAPageTooLargeByItsCachedSizeIsNotOpened(): void {
		$file = $this->file('small', 'e1', 2 * 1024 * 1024 + 1);
		$file->expects($this->never())->method('fopen');
		$this->pages->method('getPageFile')->willReturn($file);
		$this->pages->method('find')->willReturn($this->page(90, 'Onboarding'));
		$this->assertRefused('Page too large to read: 90', 'read_page', ['collectiveId' => 3, 'pageId' => 90]);
	}

	public function testAPageLargerThanItsStaleCachedSizeIsRefused(): void {
		$this->pages->method('getPageFile')->willReturn($this->file(str_repeat('a', 2 * 1024 * 1024 + 1), 'e1', 12));
		$this->pages->method('find')->willReturn($this->page(90, 'Onboarding'));
		$this->assertRefused('Page too large to read: 90', 'read_page', ['collectiveId' => 3, 'pageId' => 90]);
	}

	public function testAPageOfExactlyTheCapReads(): void {
		$content = str_repeat('a', 2 * 1024 * 1024);
		$this->pages->method('getPageFile')->willReturn($this->file($content, 'e1', 12));
		$this->pages->method('find')->willReturn($this->page(90, 'Onboarding'));
		$this->assertSame($content, $this->call('read_page', ['collectiveId' => 3, 'pageId' => 90])['structuredContent']['content']);
	}

	public function testUnknownCollectiveOrPage(): void {
		$this->pages->method('getPageFile')->willThrowException(new NotFoundException('Page not found'));
		$this->assertRefused('Not found: collective 99', 'list_pages', ['collectiveId' => 99]);
		$this->assertRefused('Not found: collective 99', 'create_page', ['collectiveId' => 99, 'title' => 'x']);
		$this->assertRefused('Not found: page 12345', 'read_page', ['collectiveId' => 3, 'pageId' => 12345]);
	}

	public function testCreateAPageWithContent(): void {
		$created = $this->page(95, 'Runbook');
		$file = $this->file('', 'e2');
		$this->pages->expects($this->once())->method('verifyEditPermissions')->with(3, 'alice')->willReturnCallback(function (): void {
			$this->writes[] = 'verify';
		});
		// Without parentId the page goes under the landing page, the one page with parentId 0.
		$this->pages->method('findAll')->with(3, 'alice')->willReturn([$this->page(90, 'Onboarding', 81), $this->page(81, 'Landing page', 0)]);
		$this->pages->expects($this->once())->method('create')->with(3, 81, 'Runbook', null, 'alice')->willReturnCallback(function () use ($created): PageInfo {
			$this->writes[] = 'create';
			return $created;
		});
		$this->pages->method('getPageFile')->with(3, 95, 'alice')->willReturn($file);
		$this->pages->expects($this->once())->method('touch')->with(3, 95, 'alice')->willReturnCallback(function () use ($created): PageInfo {
			$this->writes[] = 'touch';
			return $created;
		});
		$result = $this->call('create_page', ['collectiveId' => 3, 'title' => 'Runbook', 'content' => 'Step one'])['structuredContent'];
		$this->assertSame(['verify', 'create', 'putContent:Step one', 'touch'], $this->writes);
		$this->assertSame([95, 'Runbook', 'e2'], [$result['id'], $result['title'], $result['etag']]);
	}

	public function testCreateAnEmptyPageUnderAParent(): void {
		$this->pages->expects($this->once())->method('create')->with(3, 90, 'Child', null, 'alice')->willReturn($this->page(96, 'Child', 90));
		$this->pages->method('getPageFile')->willReturn($this->file('', 'e3'));
		$this->pages->expects($this->never())->method('touch');
		$this->assertSame(96, $this->call('create_page', ['collectiveId' => 3, 'title' => 'Child', 'parentId' => 90])['structuredContent']['id']);
		$this->assertSame([], $this->writes);
	}

	public function testCreateRefusesAnEmptyTitleAndAnUnknownParent(): void {
		$this->assertRefused('title must not be empty', 'create_page', ['collectiveId' => 3, 'title' => '  ']);
		$this->pages->method('findAll')->willReturn([]);
		$this->assertRefused('Not found: landing page of collective 3', 'create_page', ['collectiveId' => 3, 'title' => 'x']);
		$this->pages->method('create')->willThrowException(new NotFoundException('File not found'));
		$this->assertRefused('Not found: page 777', 'create_page', ['collectiveId' => 3, 'title' => 'x', 'parentId' => 777]);
	}

	public function testUpdateAPage(): void {
		$page = $this->page(90, 'Onboarding');
		$this->pages->method('getPageFile')->with(3, 90, 'alice')->willReturnOnConsecutiveCalls($this->file('old', 'e1'), $this->file('new', 'e4'));
		$this->pages->expects($this->once())->method('touch')->with(3, 90, 'alice')->willReturnCallback(function () use ($page): PageInfo {
			$this->writes[] = 'touch';
			return $page;
		});
		$result = $this->call('update_page', ['collectiveId' => 3, 'pageId' => 90, 'etag' => 'e1', 'content' => "# Onboarding\n\nUpdated"])['structuredContent'];
		$this->assertSame(["putContent:# Onboarding\n\nUpdated", 'touch'], $this->writes);
		$this->assertSame('e4', $result['etag']);
	}

	public function testAStaleEtagChangesNothing(): void {
		$this->pages->method('getPageFile')->willReturn($this->file('newer', 'e2'));
		$this->pages->expects($this->never())->method('touch');
		$this->assertRefused('Page changed since it was read: 90', 'update_page', ['collectiveId' => 3, 'pageId' => 90, 'etag' => 'e1', 'content' => 'x']);
		$this->assertSame([], $this->writes);
	}

	public function testAMemberWhoMayNotEdit(): void {
		$this->pages->method('verifyEditPermissions')->willThrowException(new NotPermittedException('Not allowed to edit collective'));
		$this->pages->expects($this->never())->method('create');
		$this->pages->expects($this->never())->method('getPageFile');
		$this->assertRefused('Not permitted: collective 4', 'create_page', ['collectiveId' => 4, 'title' => 'x']);
		$this->assertRefused('Not permitted: collective 4', 'update_page', ['collectiveId' => 4, 'pageId' => 1, 'etag' => 'e', 'content' => 'x']);
	}

	public function testTeamsAppMissing(): void {
		$this->pages->method('findAll')->willThrowException(new MissingDependencyException('circles'));
		$this->assertRefused('Collectives needs the Teams app (circles), which is not enabled', 'list_pages', ['collectiveId' => 3]);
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
			'list_collectives' => [false, ['items[].name', 'items[].emoji']],
			'list_pages' => [false, ['items[].title', 'items[].emoji', 'items[].lastUser']],
			'read_page' => [false, ['title', 'emoji', 'lastUser', 'content']],
			'create_page' => [true, []],
			'update_page' => [true, []],
		], $marks);
	}
}
