<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

use OCA\Chorus\AppInfo\Application;
use OCP\IAppConfig;

/**
 * The grant of an app nobody granted (spec: grants, "Fallback grant"): read until an admin chooses
 * none, so Chorus can be opened to every user without opening every app to them.
 *
 * Only none or read: a global write or delete would hand destructive tools for every app,
 * including apps a later release adds, to every user. Per-app defaults cover that case.
 */
class FallbackGrant {
	public const KEY = 'fallback_grant';
	public const REFUSAL = 'The fallback must be none or read';

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	public function level(): Level {
		$value = $this->appConfig->getValueString(Application::APP_ID, self::KEY, Level::Read->value);
		// A value written by hand that is not allowed never widens access beyond read.
		return $value === Level::None->value ? Level::None : Level::Read;
	}

	/**
	 * @throws InvalidGrantInputException for any level but none or read
	 */
	public function set(string $level): Level {
		$parsed = Level::tryFrom($level);
		if ($parsed !== Level::None && $parsed !== Level::Read) {
			throw new InvalidGrantInputException(self::REFUSAL);
		}
		$this->appConfig->setValueString(Application::APP_ID, self::KEY, $parsed->value);
		return $parsed;
	}
}
