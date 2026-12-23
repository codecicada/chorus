<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_Trashbin\Trash;

use OCP\Files\FileInfo;

/**
 * Stub of the Deleted files app (Nextcloud 34.0.6, same signatures in 35.0.3), for unit tests
 * only: the provider mocks it. Only what Chorus uses, with the app's signatures.
 */
interface ITrashItem extends FileInfo {
	public function getOriginalLocation(): string;

	public function getDeletedTime(): int;
}
