<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tools;

use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Providers\Calendar\CalendarToolProvider;
use OCA\Chorus\Providers\Collectives\CollectivesToolProvider;
use OCA\Chorus\Providers\Contacts\ContactsToolProvider;
use OCA\Chorus\Providers\Deck\DeckToolProvider;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCA\Chorus\Providers\News\NewsToolProvider;
use OCA\Chorus\Providers\Notes\NotesToolProvider;
use OCA\Chorus\Providers\Search\SearchToolProvider;
use OCA\Chorus\Providers\Shares\SharesToolProvider;
use OCA\Chorus\Providers\SystemTags\SystemTagsToolProvider;
use OCA\Chorus\Providers\Tables\TablesToolProvider;
use OCA\Chorus\Providers\Talk\TalkToolProvider;
use OCA\Chorus\Providers\Trash\TrashToolProvider;
use OCA\Chorus\Providers\Versions\VersionsToolProvider;
use OCA\Chorus\Providers\Whiteboard\WhiteboardToolProvider;

/**
 * The providers that Chorus incubates in lib/Providers/, by app id.
 *
 * They are not registered through RegisterToolProvidersEvent: ToolRegistry adds them under the
 * apps' own registrations, so an app that ships its own provider replaces the bundled one. A
 * provider leaves this list when its app ships its own.
 */
final class BundledProviders {
	/** @var array<string, class-string<IToolProvider>> app id => provider class */
	public const BUNDLED = [
		'files' => FilesToolProvider::class,
		'files_trashbin' => TrashToolProvider::class,
		'files_versions' => VersionsToolProvider::class,
		'calendar' => CalendarToolProvider::class,
		'contacts' => ContactsToolProvider::class,
		'notes' => NotesToolProvider::class,
		'deck' => DeckToolProvider::class,
		'spreed' => TalkToolProvider::class,
		'news' => NewsToolProvider::class,
		'whiteboard' => WhiteboardToolProvider::class,
		'collectives' => CollectivesToolProvider::class,
		'tables' => TablesToolProvider::class,
		'files_sharing' => SharesToolProvider::class,
		'systemtags' => SystemTagsToolProvider::class,
		// Chorus's own tool, over the apps above. Stays last.
		'chorus' => SearchToolProvider::class,
	];

	/**
	 * @param array<string, class-string<IToolProvider>> $providers tests pass their own list
	 */
	public function __construct(
		private array $providers = self::BUNDLED,
	) {
	}

	/**
	 * @return array<string, class-string<IToolProvider>>
	 */
	public function all(): array {
		return $this->providers;
	}
}
