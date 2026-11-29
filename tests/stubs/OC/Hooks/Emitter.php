<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OC\Hooks;

/**
 * Stub of a private Nextcloud interface. OCP\Files\IRootFolder extends it, and nextcloud/ocp
 * does not ship it, so PHPUnit cannot mock IRootFolder without this file.
 */
interface Emitter {
	public function listen($scope, $method, callable $callback);

	public function removeListener($scope = null, $method = null, ?callable $callback = null);
}
