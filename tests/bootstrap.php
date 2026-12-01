<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Unit tests run without Nextcloud. nextcloud/ocp provides the OCP interfaces.
require_once __DIR__ . '/../vendor/autoload.php';
// Private OC\ interfaces that some OCP interfaces extend.
require_once __DIR__ . '/stubs/OC/Hooks/Emitter.php';
// Stubs of the Notes app, which nextcloud/ocp does not ship; the Notes provider mocks them.
foreach (glob(__DIR__ . '/stubs/OCA/Notes/Service/*.php') ?: [] as $stub) {
	require_once $stub;
}
