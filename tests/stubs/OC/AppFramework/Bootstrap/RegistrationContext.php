<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\AppFramework\Bootstrap;

/**
 * Stub of Nextcloud's private class (34.0.6, the same signatures in 35.0.3), for unit tests only.
 * Only what Chorus uses.
 */
class RegistrationContext {
	/**
	 * @return ServiceRegistration[]
	 */
	public function getSearchProviders(): array {
		return [];
	}
}
