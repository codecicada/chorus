<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_Trashbin\Trash;

use OCP\IUser;

/**
 * Stub of the Deleted files app (Nextcloud 34.0.6, same signatures in 35.0.3), for unit tests
 * only: the provider mocks it. Only what Chorus uses, with the app's signatures. In the app, both
 * methods come from the parent interface ITrashBackend.
 */
interface ITrashManager {
	/**
	 * @return ITrashItem[]
	 */
	public function listTrashRoot(IUser $user): array;

	/**
	 * Declares no return type in the app. The default backend returns nothing, also on failure.
	 */
	public function restoreItem(ITrashItem $item);
}
