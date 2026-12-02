<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Search;

use OCP\Files\FileInfo;
use OCP\Files\Search\ISearchOrder;

/**
 * Newest first: by modification time, descending.
 */
final class Order implements ISearchOrder {
	public function getDirection(): string {
		return ISearchOrder::DIRECTION_DESCENDING;
	}

	public function getField(): string {
		return 'mtime';
	}

	public function getExtra(): string {
		return '';
	}

	public function sortFileInfo(FileInfo $a, FileInfo $b): int {
		return $b->getMtime() <=> $a->getMtime();
	}
}
