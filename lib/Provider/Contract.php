<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

/**
 * The version of the provider contract: every class in the OCA\Chorus\Provider namespace.
 *
 * Semantic versioning applies. A provider app compares this value before it registers. Changes to
 * the contract need an accepted RFC in docs/rfcs/.
 */
final class Contract {
	public const VERSION = '0.1.0';
}
