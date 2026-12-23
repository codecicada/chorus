<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_Versions\Versions;

use OCP\Files\FileInfo;
use OCP\IUser;

/**
 * Stub of the Versions app (files_versions of Nextcloud 34.0.6 and 35.0.3, which agree), for unit
 * tests only: the provider mocks it. Only what Chorus uses, with the app's signatures.
 */
interface IVersionBackend {
	/**
	 * @return IVersion[]
	 */
	public function getVersionsForFile(IUser $user, FileInfo $file): array;

	/**
	 * Some backends return nothing; the default one returns false when it changed nothing.
	 *
	 * @return bool|null
	 */
	public function rollback(IVersion $version);
}
