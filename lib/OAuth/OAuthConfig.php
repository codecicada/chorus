<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCA\Chorus\AppInfo\Application;
use OCP\IAppConfig;

/**
 * The OAuth switch (spec: oauth, "OAuth switch"), off unless an admin turns it on, and the
 * registration switch (spec: oauth, "Registration switch"), on unless an admin turns it off.
 */
class OAuthConfig {
	public const KEY = 'oauth_enabled';
	public const REGISTRATION_KEY = 'oauth_registration_enabled';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function isEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::KEY, false);
	}

	public function setEnabled(bool $enabled): void {
		$this->appConfig->setValueBool(Application::APP_ID, self::KEY, $enabled);
	}

	public function isRegistrationEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::REGISTRATION_KEY, true);
	}

	public function setRegistrationEnabled(bool $enabled): void {
		$this->appConfig->setValueBool(Application::APP_ID, self::REGISTRATION_KEY, $enabled);
	}
}
