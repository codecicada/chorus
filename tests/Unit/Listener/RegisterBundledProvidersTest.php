<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Listener;

use OCA\Chorus\Listener\RegisterBundledProviders;
use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use OCA\Chorus\Providers\Calendar\CalendarToolProvider;
use OCA\Chorus\Providers\Contacts\ContactsToolProvider;
use OCA\Chorus\Providers\Deck\DeckToolProvider;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCA\Chorus\Providers\Notes\NotesToolProvider;
use PHPUnit\Framework\TestCase;

class RegisterBundledProvidersTest extends TestCase {
	public function testRegistersEveryBundledProvider(): void {
		$event = new RegisterToolProvidersEvent();
		(new RegisterBundledProviders())->handle($event);
		$this->assertSame([
			'files' => ['class' => FilesToolProvider::class, 'bundled' => true],
			'calendar' => ['class' => CalendarToolProvider::class, 'bundled' => true],
			'contacts' => ['class' => ContactsToolProvider::class, 'bundled' => true],
			'notes' => ['class' => NotesToolProvider::class, 'bundled' => true],
			'deck' => ['class' => DeckToolProvider::class, 'bundled' => true],
		], $event->getProviders());
	}
}
