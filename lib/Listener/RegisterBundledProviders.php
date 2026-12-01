<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Listener;

use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use OCA\Chorus\Providers\Calendar\CalendarToolProvider;
use OCA\Chorus\Providers\Contacts\ContactsToolProvider;
use OCA\Chorus\Providers\Deck\DeckToolProvider;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCA\Chorus\Providers\Notes\NotesToolProvider;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Registers the providers that Chorus incubates in lib/Providers/.
 *
 * A provider leaves this list when its app ships its own provider. Until then, the app's own
 * registration already wins over the bundled one (see RegisterToolProvidersEvent::getProviders()).
 *
 * @template-implements IEventListener<Event>
 */
class RegisterBundledProviders implements IEventListener {
	/** @var array<string, class-string<IToolProvider>> app id => provider class */
	public const BUNDLED = [
		'files' => FilesToolProvider::class,
		'calendar' => CalendarToolProvider::class,
		'contacts' => ContactsToolProvider::class,
		'notes' => NotesToolProvider::class,
		'deck' => DeckToolProvider::class,
	];

	public function handle(Event $event): void {
		if (!$event instanceof RegisterToolProvidersEvent) {
			return;
		}
		foreach (self::BUNDLED as $appId => $class) {
			$event->registerBundled($appId, $class);
		}
	}
}
