<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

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
use OCA\Chorus\Tools\BundledProviders;
use PHPUnit\Framework\TestCase;

class BundledProvidersTest extends TestCase {
	public function testListsEveryBundledProvider(): void {
		$this->assertSame([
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
			'chorus' => SearchToolProvider::class,
		], (new BundledProviders())->all());
	}

	public function testTakesAnotherListForTests(): void {
		$this->assertSame([], (new BundledProviders([]))->all());
	}
}
