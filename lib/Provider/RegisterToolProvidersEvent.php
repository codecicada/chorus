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

	/** @var array<string, class-string<IToolProvider>> */
	private array $bundled = [];

	/**
	 * @param string $appId your app id; Chorus shows the tools only to users who have this app enabled
	 * @param class-string<IToolProvider> $providerClass
	 */
	public function register(string $appId, string $providerClass): void {
		$this->providers[$appId] = $providerClass;
	}

	/**
	 * For providers that Chorus incubates in lib/Providers/ until the app adopts them.
	 * An app's own registration replaces the bundled provider for that app.
	 *
	 * @internal
	 * @param class-string<IToolProvider> $providerClass
	 */
	public function registerBundled(string $appId, string $providerClass): void {
		$this->bundled[$appId] = $providerClass;
	}

	/**
	 * @return array<string, array{class: class-string<IToolProvider>, bundled: bool}>
	 */
	public function getProviders(): array {
		$providers = [];
		foreach ($this->bundled as $appId => $class) {
			$providers[$appId] = ['class' => $class, 'bundled' => true];
		}
		foreach ($this->providers as $appId => $class) {
			$providers[$appId] = ['class' => $class, 'bundled' => false];
		}
		return $providers;
	}
}
