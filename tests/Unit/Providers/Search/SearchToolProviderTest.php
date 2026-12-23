<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Search;

use OC\AppFramework\Bootstrap\Coordinator;
use OC\AppFramework\Bootstrap\RegistrationContext;
use OC\AppFramework\Bootstrap\ServiceRegistration;
use OC\Search\FilterCollection;
use OC\Search\SearchComposer;
use OCA\Chorus\Grants\GrantResolver;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Search\SearchSources;
use OCA\Chorus\Providers\Search\SearchToolProvider;
use OCA\Chorus\Providers\Search\UnifiedSearch;
use OCP\App\IAppManager;
use OCP\Calendar\ICalendar;
use OCP\Calendar\IManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class SearchToolProviderTest extends TestCase {
	private const HOST = 'https://cloud.example.com';

	/** @var array<string, array{appId: string, external: bool}> registered search providers */
	private array $registered = [];
	/** @var list<array{string, string}> further registrations: app id, search provider id */
	private array $alsoRegistered = [];
	/** @var array<string, bool> calendar uri => whether it is in the trash bin */
	private array $calendars = [];
	/** @var array<string, SearchResult|\Throwable|list<SearchResult>> what each search provider answers, by page for a list; nothing found by default */
	private array $results = [];
	/** @var array<string, Level> grants that differ from read */
	private array $grants = [];
	/** @var list<string> apps the user does not have */
	private array $disabled = [];
	/** @var array<int, list<IStorage>> file id => the storages the user reaches it through */
	private array $storages = [];
	private bool $termTooShort = false;
	/** @var list<array{string, ISearchQuery}> the searches made */
	private array $searches = [];
	/** @var list<array<string, mixed>> */
	private array $logged = [];

	protected function setUp(): void {
		foreach (SearchSources::ALL as $id => $source) {
			$this->registered[$id] = ['appId' => $source['from'], 'external' => false];
		}
	}

	private function provider(): SearchToolProvider {
		$composer = $this->createMock(SearchComposer::class);
		$composer->method('getProviders')->willReturnCallback(function (IUser $user, string $route, array $routeParameters): array {
			$this->assertSame(['alice', '', []], [$user->getUID(), $route, $routeParameters]);
			return array_map(
				fn (string $id): array => ['id' => $id, 'appId' => $this->registered[$id]['appId'], 'isExternalProvider' => $this->registered[$id]['external']],
				array_keys($this->registered),
			);
		});
		$composer->method('buildFilterList')->willReturnCallback(function (string $id, array $parameters): FilterCollection {
			if ($this->termTooShort) {
				return new FilterCollection();
			}
			$term = $this->createMock(IFilter::class);
			$term->method('get')->willReturn($parameters['term']);
			return new FilterCollection(term: $term);
		});
		$composer->method('search')->willReturnCallback(function (IUser $user, string $id, ISearchQuery $query): SearchResult {
			$this->assertSame('alice', $user->getUID());
			$this->searches[] = [$id, $query];
			$result = $this->results[$id] ?? SearchResult::complete($id, []);
			if (is_array($result)) {
				$result = $result[count(array_keys($this->searched(), $id, true)) - 1];
			}
			return $result instanceof \Throwable ? throw $result : $result;
		});

		$registrations = array_map(static fn (string $id, array $provider): array => [$provider['appId'], $id], array_keys($this->registered), $this->registered);
		$context = $this->createMock(RegistrationContext::class);
		$context->method('getSearchProviders')->willReturn(array_map(static fn (array $row): ServiceRegistration => new ServiceRegistration(...$row), [...$this->alsoRegistered, ...$registrations]));
		$coordinator = $this->createMock(Coordinator::class);
		$coordinator->method('getRegistrationContext')->willReturn($context);
		// The service name stands for the search provider's id.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $service): IProvider {
			$searchProvider = $this->createMock(IProvider::class);
			$searchProvider->method('getId')->willReturn($service);
			return $searchProvider;
		});
		$calendars = $this->createMock(IManager::class);
		$calendars->method('getCalendarsForPrincipal')->willReturnCallback(fn (string $principal, array $uris): array => array_map(function (string $uri) use ($principal): ICalendar {
			$this->assertSame('principals/users/alice', $principal);
			$calendar = $this->createMock(ICalendar::class);
			$calendar->method('getUri')->willReturn($uri);
			$calendar->method('isDeleted')->willReturn($this->calendars[$uri]);
			return $calendar;
		}, array_values(array_intersect($uris, array_keys($this->calendars)))));

		$grants = $this->createMock(GrantResolver::class);
		$grants->method('effective')->willReturnCallback(fn (IUser $user, string $app): Level => $this->grants[$app] ?? Level::Read);
		$appManager = $this->createMock(IAppManager::class);
		// Without a user the answer would be about the session, so the provider must pass one.
		$appManager->method('isEnabledForUser')->willReturnCallback(fn (string $app, ?IUser $user = null): bool => $user !== null && !in_array($app, $this->disabled, true));
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => self::HOST . $url);
		$home = $this->createMock(Folder::class);
		$home->method('getById')->willReturnCallback(fn (int $id): array => array_map(function (IStorage $storage): File {
			$file = $this->createMock(File::class);
			$file->method('getStorage')->willReturn($storage);
			return $file;
		}, $this->storages[$id] ?? []));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($home);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string $message, array $context): void {
			$this->logged[] = $context;
		});
		return new SearchToolProvider(new UnifiedSearch($composer, $coordinator, $container), $grants, $appManager, $root, $calendars, $urls, $logger);
	}

	private function context(): ToolContext {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		return new ToolContext($user);
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function search(array $arguments = []): array {
		$result = $this->provider()->callTool('search', $arguments + ['query' => 'zebra'], $this->context())->toArray();
		$this->assertArrayNotHasKey('isError', $result);
		return $result['structuredContent'];
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function refusal(array $arguments): string {
		try {
			$this->provider()->callTool('search', $arguments, $this->context());
		} catch (InvalidToolArgumentException $e) {
			return $e->getMessage();
		}
		$this->fail('The arguments were accepted');
	}

	/**
	 * @param array<string, string> $attributes
	 */
	private static function entry(string $title, string $link, string $excerpt = '', array $attributes = []): SearchResultEntry {
		$entry = new SearchResultEntry('', $title, $excerpt, $link);
		foreach ($attributes as $name => $value) {
			$entry->addAttribute($name, $value);
		}
		return $entry;
	}

	private static function file(int $id, string $path): SearchResultEntry {
		return self::entry(basename($path), self::HOST . '/f/' . $id, '', ['fileId' => (string)$id, 'path' => '/' . $path]);
	}

	private static function note(int $id, string $title, string $excerpt = ''): SearchResultEntry {
		return self::entry($title, self::HOST . '/apps/notes/note/' . $id, $excerpt);
	}

	private function storage(?bool $canSeeContent = null): IStorage {
		if ($canSeeContent === null) {
			return $this->createMock(IStorage::class);
		}
		$share = $this->createMock(IShare::class);
		$share->method('canSeeContent')->willReturn($canSeeContent);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		return $storage;
	}

	/**
	 * @return list<string>
	 */
	private function searched(): array {
		return array_column($this->searches, 0);
	}

	/**
	 * @param array<string, mixed> $data
	 * @return list<string>
	 */
	private static function titles(array $data, string $app): array {
		foreach ($data['apps'] as $group) {
			if ($group['app'] === $app) {
				return array_column($group['items'], 'title');
			}
		}
		return [];
	}

	public function testOneReadOnlyToolThatMarksItsTextUntrusted(): void {
		$tools = $this->provider()->getTools($this->context());

		$this->assertSame(['search'], array_map(static fn ($tool): string => $tool->name, $tools));
		$this->assertTrue($tools[0]->readOnly);
		$this->assertFalse($tools[0]->openWorld);
		$this->assertSame(['query'], $tools[0]->inputSchema['required']);
		$this->assertSame(['apps[].items[].title', 'apps[].items[].excerpt', 'apps[].items[].link', 'apps[].items[].ids'], $tools[0]->untrusted);
	}

	public function testUnknownToolIsRefused(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->provider()->callTool('find', ['query' => 'zebra'], $this->context());
	}

	public function testHitsAreGroupedByAppWithIds(): void {
		$this->results['files'] = SearchResult::paginated('Files', [self::file(7, 'Trips/zebra.md')], 5);
		$this->results['search-deck-card-board'] = SearchResult::complete('Deck', [self::entry('Feed the zebra', self::HOST . '/apps/deck/card/6', 'Zoo » Todo')]);

		$this->assertEquals([
			'searched' => ['files', 'calendar', 'contacts', 'notes', 'deck', 'spreed', 'news', 'collectives'],
			'apps' => [
				['app' => 'files', 'items' => [['title' => 'zebra.md', 'excerpt' => '', 'link' => self::HOST . '/f/7', 'ids' => ['path' => 'Trips/zebra.md']]], 'more' => false],
				['app' => 'deck', 'items' => [['title' => 'Feed the zebra', 'excerpt' => 'Zoo » Todo', 'link' => self::HOST . '/apps/deck/card/6', 'ids' => ['cardId' => 6]]], 'more' => false],
			],
			'warnings' => [],
		], $this->search());
	}

	public function testTheQueryIsBuiltAsNextcloudDoes(): void {
		$this->search(['query' => '  zebra ', 'apps' => ['notes'], 'limit' => 3]);

		$this->assertSame(['notes'], $this->searched());
		$query = $this->searches[0][1];
		$this->assertSame('zebra', $query->getTerm());
		$this->assertSame(3, $query->getLimit());
		$this->assertSame(ISearchQuery::SORT_DATE_DESC, $query->getSortOrder());
		$this->assertNull($query->getCursor());
	}

	public function testSearchProvidersOutsideTheMapAreNeverCalled(): void {
		foreach (['users' => 'settings', 'settings' => 'settings', 'appstore' => 'appstore', 'circles' => 'circles', 'comments' => 'comments', 'someapp' => 'someapp'] as $id => $appId) {
			$this->registered[$id] = ['appId' => $appId, 'external' => false];
		}
		$this->search();

		$this->assertEqualsCanonicalizing(array_keys(SearchSources::ALL), $this->searched());
	}

	public function testBothSignaturesOfNextcloudsProviderListAreMet(): void {
		$user = $this->createMock(IUser::class);
		$since = new \ReflectionFunction(static fn (IUser $user, string $route, array $routeParameters): array => []);
		$before = new \ReflectionFunction(static fn (string $route, array $routeParameters): array => []);

		$this->assertSame([$user, '', []], UnifiedSearch::listArguments($since, $user));
		$this->assertSame(['', []], UnifiedSearch::listArguments($before, $user));
	}

	public function testAnExternalSearchProviderIsNeverCalled(): void {
		$this->registered['notes']['external'] = true;
		$data = $this->search();

		$this->assertNotContains('notes', $this->searched());
		$this->assertNotContains('notes', $data['searched']);
	}

	public function testAKnownIdFromAnotherAppIsNeverCalled(): void {
		$this->registered['notes']['appId'] = 'someapp';
		$this->search();

		$this->assertNotContains('notes', $this->searched());
	}

	public function testAnIdThatTwoAppsRegisterIsNeverCalled(): void {
		$this->alsoRegistered = [['someapp', 'notes']];
		$this->search();

		$this->assertNotContains('notes', $this->searched());
		$this->assertContains('files', $this->searched());
	}

	public function testAnAppWithoutAReadGrantIsNotSearchedAndLeavesNoTrace(): void {
		$this->grants['spreed'] = Level::None;
		$this->results['talk-message'] = SearchResult::complete('Messages', [self::entry('bob in Secret plans', self::HOST . '/call/abc', 'zebra')]);
		$data = $this->search();

		$this->assertNotContains('talk-message', $this->searched());
		$this->assertNotContains('talk-conversations', $this->searched());
		$this->assertStringNotContainsString('spreed', (string)json_encode($data));
		$this->assertStringNotContainsString('Secret plans', (string)json_encode($data));
	}

	public function testAnAppTheUserDoesNotHaveIsNotSearched(): void {
		$this->disabled = ['deck'];
		$data = $this->search();

		$this->assertNotContains('search-deck-card-board', $this->searched());
		$this->assertNotContains('search-deck-comment', $this->searched());
		$this->assertNotContains('deck', $data['searched']);
	}

	public function testTagHitsNeedBothFilesAndTags(): void {
		$this->grants['systemtags'] = Level::None;
		$this->assertContains('files', $this->search()['searched']);
		$this->assertContains('files', $this->searched());
		$this->assertNotContains('systemtags', $this->searched());

		$this->searches = [];
		$this->grants = ['files' => Level::None];
		$this->assertNotContains('files', $this->search()['searched']);
		$this->assertNotContains('systemtags', $this->searched());
	}

	public function testNoAppToSearch(): void {
		$this->registered = [];
		$this->assertSame(['searched' => [], 'apps' => [], 'warnings' => []], $this->search());
		$this->assertSame('Not an app to search: files. Apps to search: none', $this->refusal(['query' => 'zebra', 'apps' => ['files']]));
	}

	public function testAnAppTheUserMayNotSearchIsAnsweredLikeAnUnknownOne(): void {
		$this->grants['spreed'] = Level::None;
		$this->disabled = ['deck'];
		$allowed = 'files, calendar, contacts, notes, news, collectives';

		foreach (['spreed', 'deck', 'nosuchapp', 'systemtags'] as $app) {
			$this->assertSame('Not an app to search: ' . $app . '. Apps to search: ' . $allowed, $this->refusal(['query' => 'zebra', 'apps' => ['files', $app]]));
		}
		$this->assertSame([], $this->searches);
	}

	public function testOnlyTheNamedAppsAreSearched(): void {
		$data = $this->search(['apps' => ['notes', 'files', 'notes']]);

		$this->assertSame(['files', 'notes'], $data['searched']);
		$this->assertSame(['files', 'systemtags', 'notes'], $this->searched());
	}

	public function testOneFailingSearchProviderGivesAWarning(): void {
		$this->results['search-deck-comment'] = new \RuntimeException('secret table is missing');
		$this->results['search-deck-card-board'] = SearchResult::complete('Deck', [self::entry('Zebra board', self::HOST . '/apps/deck/board/2')]);
		$this->results['notes'] = SearchResult::complete('Notes', [self::note(1, 'Zebra')]);
		$this->storages[1] = [$this->storage()];
		$data = $this->search();

		$this->assertSame(['Zebra board'], self::titles($data, 'deck'));
		$this->assertSame(['Zebra'], self::titles($data, 'notes'));
		$this->assertSame(['deck: not everything could be searched. The Nextcloud log has the details.'], $data['warnings']);
		$this->assertCount(1, $this->logged);
		$this->assertSame('search-deck-comment', $this->logged[0]['provider']);
	}

	public function testHitsPastTheLimitAreCut(): void {
		// Notes ignores the limit.
		foreach (range(1, 4) as $id) {
			$this->storages[$id] = [$this->storage()];
		}
		$this->results['notes'] = SearchResult::complete('Notes', array_map(static fn (int $id): SearchResultEntry => self::note($id, 'Note ' . $id), range(1, 4)));
		$this->results['files'] = SearchResult::paginated('Files', [self::file(5, 'a.md'), self::file(6, 'b.md')], 2);
		$data = $this->search(['limit' => 2]);

		$this->assertSame(['Note 1', 'Note 2'], self::titles($data, 'notes'));
		$this->assertSame([true, true], array_column($data['apps'], 'more'));
	}

	public function testManyAppsShareTheTotal(): void {
		$this->search(['limit' => SearchToolProvider::MAX_LIMIT]);
		$this->assertSame(intdiv(SearchToolProvider::MAX_HITS, 8), $this->searches[0][1]->getLimit());

		$this->searches = [];
		$this->search(['limit' => SearchToolProvider::MAX_LIMIT, 'apps' => ['files']]);
		$this->assertSame(SearchToolProvider::MAX_LIMIT, $this->searches[0][1]->getLimit());
	}

	public function testSearchProvidersOfOneAppTakeTurnsAndAFileIsListedOnce(): void {
		$this->results['files'] = SearchResult::paginated('Files', [self::file(1, 'one.md'), self::file(2, 'two.md')], 2);
		$this->results['systemtags'] = SearchResult::paginated('Tags', [
			self::entry('All tagged zebra …', self::HOST . '/apps/files/tags?dir=/3'),
			self::file(1, 'one.md'),
			self::file(3, 'three.md'),
		], 2);

		$this->assertSame(['one.md', 'two.md', 'three.md'], self::titles($this->search(), 'files'));
	}

	public function testContentAShareWithholdsStaysHidden(): void {
		$this->results['notes'] = SearchResult::complete('Notes', [self::note(1, 'Withheld', 'the zebra code'), self::note(2, 'Shared'), self::note(3, 'Own'), self::note(4, 'Both ways'), self::note(5, 'Gone')]);
		$this->storages = [
			1 => [$this->storage(false)],
			2 => [$this->storage(true)],
			3 => [$this->storage()],
			4 => [$this->storage(false), $this->storage()],
		];
		$data = $this->search(['limit' => 3]);

		$this->assertSame(['Shared', 'Own', 'Both ways'], self::titles($data, 'notes'));
		$this->assertStringNotContainsString('Withheld', (string)json_encode($data));
		$this->assertFalse($data['apps'][0]['more'], 'a withheld note must not show as one more hit');
	}

	public function testWhatIsInADeletedCalendarStaysHidden(): void {
		$event = static fn (string $calendar): SearchResultEntry => self::entry('In ' . $calendar, self::HOST . '/apps/calendar/edit/' . base64_encode('/remote.php/dav/calendars/alice/' . $calendar . '/e.ics'));
		$this->calendars = ['old' => true, 'personal' => false];
		$this->results['calendar'] = SearchResult::paginated('Events', [$event('old'), $event('personal'), $event('subscribed')], 3);

		$this->assertSame(['In personal', 'In subscribed'], self::titles($this->search(), 'calendar'));
	}

	public function testAPageWithHitsLeftOutIsFollowedByTheNext(): void {
		$message = static fn (int $id): SearchResultEntry => self::entry('Message ' . $id, self::HOST . '/call/abc#message_' . $id, '', ['conversation' => 'abc', 'messageId' => (string)$id]);
		// Talk's cursor counts the messages it read, expired ones included.
		$this->results['talk-message'] = [SearchResult::paginated('Messages', [], 2), SearchResult::paginated('Messages', [$message(3)], 4), SearchResult::paginated('Messages', [$message(2), $message(1)], 6)];
		$data = $this->search(['apps' => ['spreed'], 'limit' => 2]);

		$this->assertSame(['Message 3', 'Message 2'], self::titles($data, 'spreed'));
		$this->assertTrue($data['apps'][0]['more']);
		$this->assertSame([null, 2, 4], array_map(static fn (array $search): mixed => $search[1]->getCursor(), array_values(array_filter($this->searches, static fn (array $search): bool => $search[0] === 'talk-message'))));
	}

	public function testPagesAreBounded(): void {
		$page = static fn (int $number, bool $empty = false): SearchResult => SearchResult::paginated('Messages', $empty ? [] : [self::entry('Message ' . $number, self::HOST . '/call/abc#message_' . $number)], $number * 5);
		$this->results['talk-message'] = [$page(1), $page(2), $page(3)];
		$data = $this->search(['apps' => ['spreed']]);
		$this->assertSame(['Message 1', 'Message 2', 'Message 3'], self::titles($data, 'spreed'));
		$this->assertTrue($data['apps'][0]['more']);

		// Nothing on the first two pages: there is nothing to find.
		$this->searches = [];
		$this->results['talk-message'] = [$page(1, true), $page(2, true)];
		$this->assertSame([], $this->search(['apps' => ['spreed']])['apps']);
		$this->assertCount(2, array_keys($this->searched(), 'talk-message', true));
	}

	public function testTextIsBounded(): void {
		$this->results['search-deck-comment'] = SearchResult::complete('Comments', [
			self::entry(str_repeat('é', 500), '/apps/deck/#/board/2/card/6/comments/1', "line\n\x07one\t" . str_repeat('x', 5000)),
			self::entry("bad \xff byte", 'javascript:alert(1)'),
			self::entry('long link', self::HOST . '/' . str_repeat('a', 3000)),
		]);
		$items = $this->search(['apps' => ['deck']])['apps'][0]['items'];

		$this->assertSame(SearchToolProvider::MAX_TITLE, mb_strlen($items[0]['title']));
		$this->assertSame(SearchToolProvider::MAX_EXCERPT, mb_strlen($items[0]['excerpt']));
		$this->assertStringStartsWith('line one xxx', $items[0]['excerpt']);
		$this->assertStringEndsWith('…', $items[0]['excerpt']);
		$this->assertSame(self::HOST . '/apps/deck/#/board/2/card/6/comments/1', $items[0]['link']);
		$this->assertSame('bad ? byte', $items[1]['title']);
		$this->assertSame(['', ''], [$items[1]['link'], $items[2]['link']]);
		$this->assertEquals(new \stdClass(), $items[1]['ids']);
	}

	public function testBadArgumentsAreRefused(): void {
		$this->assertSame('query must not be empty', $this->refusal(['query' => "  \t"]));
		$this->assertSame('query must not be empty', $this->refusal([]));
		$this->assertSame('limit must be an integer from 1 to 25', $this->refusal(['query' => 'zebra', 'limit' => 26]));
		$this->assertSame('apps must be an array', $this->refusal(['query' => 'zebra', 'apps' => 'files']));
		$this->termTooShort = true;
		$this->assertSame('query is too short for this Nextcloud', $this->refusal(['query' => 'z']));
	}

	/**
	 * Links and attributes as seen in Nextcloud 35.0.3.
	 *
	 * @return array<string, array{string, string, array<string, string>, array<string, int|string>}>
	 */
	public static function hits(): array {
		$event = base64_encode('/remote.php/dav/calendars/alice/personal/aa4e92ea.ics');
		return [
			'file' => ['files', '/index.php/f/88', ['fileId' => '88', 'path' => '/Trips/a.md'], ['path' => 'Trips/a.md']],
			'event' => ['calendar', '/index.php/apps/calendar/edit/' . $event, ['createdAt' => '1'], ['calendar' => 'personal', 'eventId' => 'aa4e92ea.ics']],
			'event link of another shape' => ['calendar', '/index.php/apps/calendar/edit/new', [], []],
			'task' => ['tasks', '/index.php/apps/tasks/calendars/home/tasks/b1.ics', [], ['calendar' => 'home', 'taskId' => 'b1.ics']],
			'contact' => ['contacts', '/index.php/apps/contacts/direct/contact/1467b19a~my%20book', [], ['addressBook' => 'my book']],
			'note' => ['notes', '/index.php/apps/notes/note/80', [], ['noteId' => 80]],
			'board' => ['search-deck-card-board', '/index.php/apps/deck/board/2', [], ['boardId' => 2]],
			'card' => ['search-deck-card-board', '/index.php/apps/deck/card/6', [], ['cardId' => 6]],
			'card comment' => ['search-deck-comment', '/index.php/apps/deck/#/board/2/card/6/comments/1', [], ['boardId' => 2, 'cardId' => 6, 'commentId' => 1]],
			'conversation' => ['talk-conversations', '/index.php/call/45ujwd58', ['conversation' => '45ujwd58'], ['token' => '45ujwd58']],
			'message' => ['talk-message', '/index.php/call/45ujwd58#message_3', ['conversation' => '45ujwd58', 'messageId' => '3', 'actorId' => 'bob'], ['token' => '45ujwd58', 'messageId' => 3]],
			'news item' => ['news_item', '/index.php/apps/news/item/12', [], ['itemId' => 12]],
			'feed' => ['news_feed', '/index.php/apps/news/feed/4', [], ['feedId' => 4]],
			'news folder' => ['news_folder', '/index.php/apps/news/folder/5', [], ['folderId' => 5]],
			'collective' => ['collectives', '/index.php/apps/collectives/Team-2026', [], []],
			'page' => ['collectives-pages', '/index.php/apps/collectives/Zebra-handbook-1/Zebra-care-88', [], ['collectiveId' => 1, 'pageId' => 88]],
			'page without a slug' => ['collectives-pages', '/index.php/apps/collectives/Zebra-handbook-1/Care/Plan-2026?fileId=89', [], ['collectiveId' => 1, 'pageId' => 89]],
			'landing page' => ['collectives-page-content', '/index.php/apps/collectives/Zebra-handbook-1', [], ['collectiveId' => 1]],
		];
	}

	/**
	 * @param array<string, string> $attributes
	 * @param array<string, int|string> $expected
	 */
	#[DataProvider('hits')]
	public function testIdsOfAHit(string $source, string $link, array $attributes, array $expected): void {
		$this->assertSame($expected, SearchSources::ids($source, self::HOST . $link, $attributes));
	}
}
