<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Migration;

use Closure;
use OCA\Chorus\Grants\UserGrantIdRepair;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Stores user grants under the user's own id (spec: grants). No schema change.
 */
class Version001704Date20261207000000 extends SimpleMigrationStep {
	public function __construct(
		private UserGrantIdRepair $repair,
	) {
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$repaired = $this->repair->run();
		if ($repaired > 0) {
			$output->info('Chorus: stored ' . $repaired . ' user grant(s) under the user\'s own id');
		}
	}
}
