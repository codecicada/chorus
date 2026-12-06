<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Db;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Feed {
	public function getId(): int {
		return 0;
	}

	public function getTitle(): ?string {
		return null;
	}

	public function getUrl(): string {
		return '';
	}

	public function getLink(): ?string {
		return null;
	}

	public function getFolderId(): ?int {
		return null;
	}

	public function getUnreadCount(): int {
		return 0;
	}

	public function getLastUpdateError(): ?string {
		return null;
	}

	public function setFolderId(?int $folderId): Feed {
		return $this;
	}

	public function setTitle(string $title): Feed {
		return $this;
	}
}
