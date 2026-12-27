<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Settings;

use OCA\Chorus\AppInfo\Application;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * The Chorus personal page: the user's MCP clients (spec: oauth, "Personal settings section").
 * js/personal-settings.js lists them, changes their level and revokes them through OAuthClientsApiController. The page is
 * there whether OAuth is on or off, since tokens issued while it was on stay stored. A second list
 * shows the clients with an app password (spec: app-clients), through AppClientsApiController.
 * Below them, js/tool-calls.js lists what the clients did, from ToolCallsApiController (spec: tool-call-log,
 * "Personal settings section").
 */
class Personal implements ISettings {
	public function __construct(
		private IInitialState $initialState,
		private IURLGenerator $urlGenerator,
	) {
	}

	public function getForm(): TemplateResponse {
		$this->initialState->provideInitialState('clientsEndpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.oAuthClientsApi.index'));
		$this->initialState->provideInitialState('appClientsEndpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.appClientsApi.index'));
		$this->initialState->provideInitialState('toolCallsEndpoint', $this->urlGenerator->linkToOCSRouteAbsolute('chorus.toolCallsApi.index'));
		$this->addAssets();
		return new TemplateResponse(Application::APP_ID, 'settings/personal', [
			'securityUrl' => $this->urlGenerator->linkToRoute('settings.PersonalSettings.index', ['section' => 'security']),
		], '');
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
		Util::addScript(Application::APP_ID, 'personal-settings');
		Util::addStyle(Application::APP_ID, 'personal-settings');
		Util::addScript(Application::APP_ID, 'tool-calls');
		Util::addStyle(Application::APP_ID, 'tool-calls');
	}
}
