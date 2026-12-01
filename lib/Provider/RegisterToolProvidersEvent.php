<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

use OCP\EventDispatcher\Event;

/**
 * Chorus dispatches this event to collect the tool providers of all enabled apps.
 *
 * In your app's Application::register():
 *
 *     $context->registerEventListener(RegisterToolProvidersEvent::class, RegisterToolsListener::class);
 *
 * In the listener:
 *
 *     if ($event instanceof RegisterToolProvidersEvent) {
 *         $event->register('deck', DeckToolProvider::class);
 *     }
 *
 * Your app does not need Chorus installed. PHP does not autoload a class for ::class or instanceof,
 * and the event never fires without Chorus, so your provider class is never loaded.
 */
final class RegisterToolProvidersEvent extends Event {
	/** @var array<string, class-string<IToolProvider>> */
	private array $providers = [];

	/**
	 * @param string $appId your app id; Chorus shows the tools only to users who have this app enabled
	 * @param class-string<IToolProvider> $providerClass
	 */
	public function register(string $appId, string $providerClass): void {
		$this->providers[$appId] = $providerClass;
	}

	/**
	 * The registrations, as app id => provider class. Chorus reads this after dispatching the
	 * event; apps only call register().
	 *
	 * @return array<string, class-string<IToolProvider>>
	 */
	public function getProviders(): array {
		return $this->providers;
	}
}
