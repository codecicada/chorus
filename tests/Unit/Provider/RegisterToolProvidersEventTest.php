<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Provider;

use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use PHPUnit\Framework\TestCase;

class RegisterToolProvidersEventTest extends TestCase {
	public function testAppRegistrationReplacesBundledProvider(): void {
		$event = new RegisterToolProvidersEvent();
		$event->registerBundled('deck', 'Bundled\\DeckProvider');
		$event->register('deck', 'OCA\\Deck\\Mcp\\DeckProvider');

		$this->assertSame(
			['deck' => ['class' => 'OCA\\Deck\\Mcp\\DeckProvider', 'bundled' => false]],
			$event->getProviders(),
		);
	}

	public function testAppRegistrationWinsWhicheverOrderListenersRun(): void {
		$event = new RegisterToolProvidersEvent();
		$event->register('deck', 'OCA\\Deck\\Mcp\\DeckProvider');
		$event->registerBundled('deck', 'Bundled\\DeckProvider');

		$this->assertFalse($event->getProviders()['deck']['bundled']);
	}

	public function testBundledProviderIsKeptWhenTheAppRegistersNone(): void {
		$event = new RegisterToolProvidersEvent();
		$event->registerBundled('files', 'Bundled\\FilesProvider');

		$this->assertSame(['files' => ['class' => 'Bundled\\FilesProvider', 'bundled' => true]], $event->getProviders());
	}
}
