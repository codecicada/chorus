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
	public function testGetProvidersReturnsAppIdToClass(): void {
		$event = new RegisterToolProvidersEvent();
		$event->register('deck', 'OCA\\Deck\\Mcp\\DeckProvider');
		$event->register('notes', 'OCA\\Notes\\Mcp\\NotesProvider');
		$this->assertSame([
			'deck' => 'OCA\\Deck\\Mcp\\DeckProvider',
			'notes' => 'OCA\\Notes\\Mcp\\NotesProvider',
		], $event->getProviders());
	}

	public function testALaterRegistrationReplacesTheEarlierOne(): void {
		$event = new RegisterToolProvidersEvent();
		$event->register('deck', 'First\\Provider');
		$event->register('deck', 'Second\\Provider');
		$this->assertSame(['deck' => 'Second\\Provider'], $event->getProviders());
	}

	public function testAppsCanOnlyRegisterTheirOwnProviders(): void {
		$methods = array_map(
			static fn (\ReflectionMethod $method): string => $method->getName(),
			(new \ReflectionClass(RegisterToolProvidersEvent::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
		);
		$this->assertContains('register', $methods);
		$this->assertContains('getProviders', $methods);
		$this->assertNotContains('registerBundled', $methods);
	}
}
