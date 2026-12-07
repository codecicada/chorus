<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Settings;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * The Chorus admin page: OAuth sign-in and grants. The page is server-rendered; js/admin-settings.js
 * switches OAuth through OAuthSettingsApiController and changes grants through GrantsApiController.
 */
class Admin implements ISettings {
	public function __construct(
		private IInitialState $initialState,
		private IURLGenerator $urlGenerator,
		private ToolRegistry $registry,
		private OAuthConfig $oauth,
		private FallbackGrant $fallbackGrant,
	) {
	}

	public function getForm(): TemplateResponse {
		$this->initialState->provideInitialState('endpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.grantsApi.index'));
		$this->initialState->provideInitialState('apps', $this->registry->appIds());
		$this->initialState->provideInitialState('levels', array_map(static fn (Level $level): string => $level->value, Level::cases()));
		$this->initialState->provideInitialState('oauthEndpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.oAuthSettingsApi.show'));
		$this->initialState->provideInitialState('oauthEnabled', $this->oauth->isEnabled());
		$this->initialState->provideInitialState('oauthRegistration', $this->oauth->isRegistrationEnabled());
		$this->initialState->provideInitialState('fallbackEndpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.grantsApi.fallback'));
		$this->addAssets();
		return new TemplateResponse(Application::APP_ID, 'settings/admin', ['fallback' => $this->fallbackGrant->level()->value], '');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}

	/**
	 * Separate so unit tests, which run without Nextcloud, can skip it.
	 */
	protected function addAssets(): void {
		Util::addScript(Application::APP_ID, 'admin-settings');
		Util::addStyle(Application::APP_ID, 'admin-settings');
	}
}
