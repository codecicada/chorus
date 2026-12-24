<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Search;

/**
 * The unified search providers Chorus may call, each with the Chorus apps whose grants open it.
 *
 * The list is fixed and fails closed: a search provider that is not here (users, settings, the app
 * store, teams, file comments, an app Chorus does not know, a service outside Nextcloud) is never
 * called. Ids seen in Nextcloud 34.0.6 and 35.0.3, Deck 1.19.4, Talk 25.0.10, Notes 6.1.2,
 * News 30.0.0 and Collectives 4.9.0.
 */
final class SearchSources {
	/**
	 * Search provider id => what Chorus knows about it:
	 *  - from: the app that registers it. The same id from another app is not called.
	 *  - app: the Chorus app its hits are listed under.
	 *  - needs: the apps the user must have enabled, with at least the grant read on each.
	 *  - link: patterns for the ids in a hit's link, whose named groups name the ids.
	 *  - attributes: hit attribute => id name.
	 *  - gaps: it can leave hits out of a page (an expired message, an unreadable event).
	 *  - content: the hits quote file content, so a share that withholds it hides them. Names the
	 *    id that is the file's.
	 *
	 * Apps are searched, and their hits listed, in this order.
	 */
	public const ALL = [
		'files' => ['from' => 'files', 'app' => 'files', 'needs' => ['files'], 'attributes' => ['path' => 'path']],
		// Files that carry a matching tag: a hit shows a file and the names of its tags.
		'systemtags' => ['from' => 'systemtags', 'app' => 'files', 'needs' => ['files', 'systemtags'], 'attributes' => ['path' => 'path']],
		'calendar' => ['from' => 'dav', 'app' => 'calendar', 'needs' => ['calendar'], 'gaps' => true],
		'tasks' => ['from' => 'dav', 'app' => 'calendar', 'needs' => ['calendar'], 'link' => ['#/calendars/(?<calendar>[^/]+)/tasks/(?<taskId>[^/]+)$#'], 'gaps' => true],
		'contacts' => ['from' => 'dav', 'app' => 'contacts', 'needs' => ['contacts'], 'link' => ['#~(?<addressBook>[^/~]+)$#']],
		'notes' => ['from' => 'notes', 'app' => 'notes', 'needs' => ['notes'], 'link' => ['#/note/(?<noteId>\d+)$#'], 'content' => 'noteId'],
		'search-deck-card-board' => ['from' => 'deck', 'app' => 'deck', 'needs' => ['deck'], 'link' => ['#/card/(?<cardId>\d+)$#', '#/board/(?<boardId>\d+)$#']],
		'search-deck-comment' => ['from' => 'deck', 'app' => 'deck', 'needs' => ['deck'], 'link' => ['#/board/(?<boardId>\d+)/card/(?<cardId>\d+)/comments/(?<commentId>\d+)$#']],
		'talk-conversations' => ['from' => 'spreed', 'app' => 'spreed', 'needs' => ['spreed'], 'attributes' => ['conversation' => 'token']],
		'talk-message' => ['from' => 'spreed', 'app' => 'spreed', 'needs' => ['spreed'], 'attributes' => ['conversation' => 'token', 'messageId' => 'messageId'], 'gaps' => true],
		'news_item' => ['from' => 'news', 'app' => 'news', 'needs' => ['news'], 'link' => ['#/item/(?<itemId>\d+)$#']],
		'news_feed' => ['from' => 'news', 'app' => 'news', 'needs' => ['news'], 'link' => ['#/feed/(?<feedId>\d+)$#']],
		'news_folder' => ['from' => 'news', 'app' => 'news', 'needs' => ['news'], 'link' => ['#/folder/(?<folderId>\d+)$#']],
		// A collective's own link holds its name only, so its hit carries no id.
		'collectives' => ['from' => 'collectives', 'app' => 'collectives', 'needs' => ['collectives']],
		'collectives-pages' => ['from' => 'collectives', 'app' => 'collectives', 'needs' => ['collectives'], 'link' => self::PAGE_LINK],
		'collectives-page-content' => ['from' => 'collectives', 'app' => 'collectives', 'needs' => ['collectives'], 'link' => self::PAGE_LINK],
	];

	/**
	 * <collective>-<id>/<page>-<id>, or <collective>-<id>/<path>?fileId=<id> for a page without a
	 * slug. A collective without a slug has its name in place of <collective>-<id>. Collectives
	 * gives a slug to every name with a letter or a digit, so such a name never ends like an id.
	 */
	private const PAGE_LINK = [
		'#/apps/collectives/[^/?]*-(?<collectiveId>\d+)/[^/?]*-(?<pageId>\d+)$#',
		'#/apps/collectives/[^/?]*-(?<collectiveId>\d+)(?:/[^?]*)?\?fileId=(?<pageId>\d+)$#',
		'#/apps/collectives/[^/?]*-(?<collectiveId>\d+)$#',
	];

	/** Ids that Chorus tools take as an integer. The others are text. */
	private const INTEGERS = ['noteId', 'boardId', 'cardId', 'commentId', 'messageId', 'itemId', 'feedId', 'folderId', 'collectiveId', 'pageId'];

	/**
	 * The ids in a hit that Chorus's own tools take, by name. A hit whose link has another shape
	 * than the ones above gives none rather than a wrong one.
	 *
	 * @param array<string, string> $attributes
	 * @return array<string, int|string>
	 */
	public static function ids(string $source, string $link, array $attributes): array {
		$definition = self::ALL[$source];
		$found = [];
		foreach ($definition['attributes'] ?? [] as $attribute => $name) {
			$found[$name] = (string)($attributes[$attribute] ?? '');
		}
		foreach ($definition['link'] ?? [] as $pattern) {
			if (preg_match($pattern, $link, $match) === 1) {
				$found += array_filter($match, is_string(...), ARRAY_FILTER_USE_KEY);
				break;
			}
		}
		if ($source === 'calendar') {
			$found += self::eventIds($link);
		}

		$ids = [];
		foreach ($found as $name => $value) {
			if ($name === 'path') {
				// As files_search gives it: relative to the user's files.
				$value = ltrim($value, '/');
			} elseif ($name === 'addressBook') {
				// The only link among these that Nextcloud builds with URL encoding.
				$value = rawurldecode($value);
			}
			if (in_array($name, self::INTEGERS, true)) {
				$value = ctype_digit($value) ? (int)$value : 0;
			}
			if ($value !== '' && $value !== 0) {
				$ids[$name] = $value;
			}
		}
		return $ids;
	}

	/**
	 * The Calendar app's link ends with the event's WebDAV address in base64:
	 * .../remote.php/dav/calendars/<user>/<calendar>/<event>.ics
	 *
	 * @return array<string, string>
	 */
	private static function eventIds(string $link): array {
		if (preg_match('#/apps/calendar/edit/(.+)$#', $link, $match) !== 1) {
			return [];
		}
		$address = base64_decode($match[1], true);
		if ($address === false || preg_match('#/calendars/[^/]+/([^/]+)/([^/]+)$#', $address, $match) !== 1) {
			return [];
		}
		return ['calendar' => $match[1], 'eventId' => $match[2]];
	}
}
