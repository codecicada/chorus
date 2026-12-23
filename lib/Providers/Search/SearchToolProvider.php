<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Search;

use OCA\Chorus\Grants\GrantResolver;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\App\IAppManager;
use OCP\Calendar\IManager;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\ISharedStorage;
use OCP\IURLGenerator;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * One search over the user's apps, under Chorus's own app id: chorus_search.
 *
 * The grant on chorus opens this tool, not the apps it searches. So, unlike other providers, this
 * one asks for the user's grant on every app itself, and searches only the apps the user has
 * enabled and may read. Nextcloud registers search providers before Chorus signs a token's user
 * in, so a registered search provider does not mean that the user has its app. Nextcloud checks
 * that itself only since 34.0.7 and 35.0.4.
 */
class SearchToolProvider implements IToolProvider {
	public const DEFAULT_LIMIT = 5;
	public const MAX_LIMIT = 25;
	/** Hits in one result, over all apps: many apps share it, so each then shows fewer than MAX_LIMIT. */
	public const MAX_HITS = 100;
	/** Characters, as JSON Schema counts them. */
	public const MAX_QUERY_LENGTH = 200;
	public const MAX_TITLE = 200;
	public const MAX_EXCERPT = 300;
	/** A longer link is left out: a cut one would not work. */
	public const MAX_LINK = 2000;
	/** Pages to read of a search provider that leaves hits out of a page. */
	private const MAX_PAGES = 3;

	public function __construct(
		private UnifiedSearch $search,
		private GrantResolver $grants,
		private IAppManager $appManager,
		private IRootFolder $rootFolder,
		private IManager $calendarManager,
		private IURLGenerator $urlGenerator,
		private LoggerInterface $logger,
	) {
	}

	public function getTools(ToolContext $context): array {
		return [
			new ToolDefinition(
				'search', 'Search every app',
				'Search the user\'s Nextcloud apps at once: files (names and tags), calendar (events and tasks), contacts, notes, deck (boards, cards and comments), spreed (Talk conversations and messages), news and collectives.'
					. ' Hits are grouped by app. ids holds what other Chorus tools take: path for files_read, noteId for notes_read, cardId for deck_list_comments, token for spreed_list_messages, itemId for news_read_item, collectiveId and pageId for collectives_read_page, calendar with eventId or taskId for the calendar tools, addressBook for contacts_search.'
					. ' searched names the apps that were searched; more says that an app may have more hits.',
				[
					'type' => 'object',
					'properties' => [
						'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => self::MAX_QUERY_LENGTH, 'description' => 'Text to look for.'],
						'apps' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64], 'minItems' => 1, 'maxItems' => 20, 'description' => 'Only these apps, for example ["files", "notes"]. Default: every app the user can search.'],
						'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'At most this many hits per app. Default ' . self::DEFAULT_LIMIT . '. One result holds at most ' . self::MAX_HITS . ' hits, shared between the apps searched.'],
					],
					'required' => ['query'],
				],
				readOnly: true,
				untrusted: ['apps[].items[].title', 'apps[].items[].excerpt', 'apps[].items[].link', 'apps[].items[].ids'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		return match ($name) {
			'search' => $this->search($context->user, $arguments),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function search(IUser $user, array $arguments): ToolResult {
		$query = is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
		if ($query === '') {
			throw new InvalidToolArgumentException('query must not be empty');
		}
		$limit = $arguments['limit'] ?? self::DEFAULT_LIMIT;
		if (!is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to ' . self::MAX_LIMIT);
		}

		$sources = self::chosen($this->searchable($user), $arguments['apps'] ?? null);
		$limit = min($limit, intdiv(self::MAX_HITS, max(1, count($sources))));

		$apps = [];
		$warnings = [];
		foreach ($sources as $app => $ids) {
			$lists = [];
			$more = false;
			$failed = false;
			foreach ($ids as $source) {
				try {
					[$hits, $sourceHasMore] = $this->hits($user, $source, $query, $limit);
				} catch (InvalidToolArgumentException $e) {
					throw $e;
				} catch (\Throwable $e) {
					$this->logger->error('Search provider {provider} of app {appId} failed', ['provider' => $source, 'appId' => $app, 'exception' => $e]);
					$failed = true;
					continue;
				}
				$lists[] = $hits;
				$more = $more || $sourceHasMore;
			}
			$hits = self::interleave($lists);
			if ($hits !== []) {
				$apps[] = ['app' => $app, 'items' => array_slice($hits, 0, $limit), 'more' => $more || count($hits) > $limit];
			}
			if ($failed) {
				$warnings[] = $app . ': not everything could be searched. The Nextcloud log has the details.';
			}
		}
		return ToolResult::data(['searched' => array_keys($sources), 'apps' => $apps, 'warnings' => $warnings]);
	}

	/**
	 * The search providers this user may use, by app.
	 *
	 * @return array<string, list<string>> app id => search provider ids
	 */
	private function searchable(IUser $user): array {
		$allowed = [];
		$searchable = [];
		foreach ($this->search->available($user) as $id) {
			$source = SearchSources::ALL[$id];
			foreach ($source['needs'] as $app) {
				$allowed[$app] ??= $this->appManager->isEnabledForUser($app, $user)
					&& $this->grants->effective($user, $app)->allows(Level::Read);
				if (!$allowed[$app]) {
					continue 2;
				}
			}
			$searchable[$source['app']][] = $id;
		}
		return $searchable;
	}

	/**
	 * Keeps the apps the client named. An app the user may not search gets the answer an app that
	 * does not exist gets.
	 *
	 * @param array<string, list<string>> $searchable
	 * @return array<string, list<string>>
	 */
	private static function chosen(array $searchable, mixed $apps): array {
		if ($apps === null) {
			return $searchable;
		}
		if (!is_array($apps)) {
			throw new InvalidToolArgumentException('apps must be an array');
		}
		foreach ($apps as $app) {
			if (!is_string($app) || !isset($searchable[$app])) {
				throw new InvalidToolArgumentException('Not an app to search: ' . (is_string($app) ? $app : get_debug_type($app))
					. '. Apps to search: ' . ($searchable === [] ? 'none' : implode(', ', array_keys($searchable))));
			}
		}
		return array_intersect_key($searchable, array_flip($apps));
	}

	/**
	 * One search provider's hits, at most $limit, and whether it may have more.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: bool}
	 */
	private function hits(IUser $user, string $source, string $query, int $limit): array {
		$hits = [];
		$cursor = null;
		for ($page = 1; ; $page++) {
			$result = $this->search->page($user, $source, $query, $limit, $cursor);
			foreach ($result['entries'] as $entry) {
				$entry = $entry->jsonSerialize();
				$link = $this->link($entry['resourceUrl']);
				$ids = SearchSources::ids($source, $link, $entry['attributes']);
				if (!$this->shows($user, $source, $ids)) {
					continue;
				}
				if (count($hits) === $limit) {
					// Some search providers ignore the limit, and a second page can pass it.
					return [$hits, true];
				}
				$hits[] = [
					'title' => self::text($entry['title'], self::MAX_TITLE),
					'excerpt' => self::text($entry['subline'], self::MAX_EXCERPT),
					'link' => mb_strlen($link) > self::MAX_LINK ? '' : $link,
					// An object also when empty.
					'ids' => $ids === [] ? new \stdClass() : $ids,
				];
			}
			if (count($hits) === $limit) {
				return [$hits, $result['isPaginated']];
			}
			// A short page is the last one, except where hits are left out of a page after it is
			// read. There the cursor counts the rows read, so a full count means there may be more.
			// Talk's always counts a full page, so an empty second page ends it too.
			$cursor = $result['cursor'];
			if (!isset(SearchSources::ALL[$source]['gaps']) || !$result['isPaginated'] || (int)$cursor < $page * $limit
				|| ($page > 1 && $result['entries'] === [])) {
				return [$hits, false];
			}
			if ($page === self::MAX_PAGES) {
				return [$hits, true];
			}
		}
	}

	/**
	 * Whether to list this hit. Nextcloud's search leaves these checks to its callers.
	 *
	 * @param array<string, int|string> $ids
	 */
	private function shows(IUser $user, string $source, array $ids): bool {
		if ($source === 'systemtags') {
			// Beside files, the tag search gives one entry per tag, which systemtags_list_tags covers.
			return isset($ids['path']);
		}
		if (isset($ids['calendar'])) {
			// Nextcloud's search also finds what is in a calendar in the trash bin.
			return !$this->isDeletedCalendar($user, (string)$ids['calendar']);
		}
		$fileId = SearchSources::ALL[$source]['content'] ?? null;
		if ($fileId === null) {
			return true;
		}
		// The search matched and quotes the file's content, so when a share withholds that content
		// even the hit would tell something about it. Without an id there is nothing to check.
		return isset($ids[$fileId]) && $this->canSeeContent($user, (int)$ids[$fileId]);
	}

	private function isDeletedCalendar(IUser $user, string $uri): bool {
		$calendars = $this->calendarManager->getCalendarsForPrincipal('principals/users/' . $user->getUID(), [$uri]);
		foreach ($calendars as $calendar) {
			if ($calendar->getUri() === $uri) {
				return $calendar->isDeleted();
			}
		}
		// A subscription, for one, is not in this list.
		return false;
	}

	/**
	 * Nextcloud enforces a share without download in WebDAV (OCA\DAV\DAV\ViewOnlyPlugin), not in
	 * the file API that apps search through, so the provider checks it itself.
	 */
	private function canSeeContent(IUser $user, int $fileId): bool {
		foreach ($this->rootFolder->getUserFolder($user->getUID())->getById($fileId) as $node) {
			$storage = $node->getStorage();
			if (!$storage->instanceOfStorage(ISharedStorage::class)) {
				return true;
			}
			/** @var ISharedStorage $storage */
			if ($storage->getShare()->canSeeContent()) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The apps' hits in turns, so the first search provider does not use up the app's limit. A hit
	 * two of them give (a file found by name and by tag) stays once.
	 *
	 * @param list<list<array<string, mixed>>> $lists
	 * @return list<array<string, mixed>>
	 */
	private static function interleave(array $lists): array {
		$hits = [];
		$seen = [];
		for ($i = 0, $longest = max([0, ...array_map(count(...), $lists)]); $i < $longest; $i++) {
			foreach ($lists as $list) {
				$link = $list[$i]['link'] ?? '';
				if (!isset($list[$i]) || isset($seen[$link])) {
					continue;
				}
				if ($link !== '') {
					$seen[$link] = true;
				}
				$hits[] = $list[$i];
			}
		}
		return $hits;
	}

	/**
	 * An absolute web address, or an empty string for anything else.
	 */
	private function link(string $link): string {
		if (str_starts_with($link, '/')) {
			$link = $this->urlGenerator->getAbsoluteURL($link);
		}
		return preg_match('#^https?://#i', $link) === 1 ? mb_scrub($link) : '';
	}

	/**
	 * One line of valid UTF-8 without control characters, cut to $max characters.
	 */
	private static function text(string $text, int $max): string {
		$text = trim((string)preg_replace('/[\p{Cc}\s]+/u', ' ', mb_scrub($text)));
		return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
	}
}
