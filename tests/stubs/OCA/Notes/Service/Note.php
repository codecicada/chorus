<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Notes\Service;

use OCP\Files\File;

/**
 * Stub of the Notes app (6.1.1), for unit tests only: the provider mocks it. Only the methods
 * Chorus calls, with the app's signatures.
 */
class Note {
	public function getId(): int {
		return 0;
	}

	public function getTitle(): string {
		return '';
	}

	public function getCategory(): string {
		return '';
	}

	public function getContent(): string {
		return '';
	}

	public function getModified(): int {
		return 0;
	}

	public function getFavorite(): bool {
		return false;
	}

	public function getReadOnly(): bool {
		return false;
	}

	public function setTitleCategory(string $title, ?string $category = null): void {
	}

	public function setContent(string $content): void {
	}

	public function setFavorite(bool $favorite): void {
	}

	public function getFile(): File {
		throw new \LogicException(stub);
	}
}
