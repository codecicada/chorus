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
class Item {
	public function getId(): int {
		return 0;
	}

	public function getFeedId(): int {
		return 0;
	}

	public function getTitle(): ?string {
		return null;
	}

	public function getUrl(): ?string {
		return null;
	}

	public function getAuthor(): ?string {
		return null;
	}

	public function getPubDate(): ?int {
		return null;
	}

	public function getBody(): ?string {
		return null;
	}

	public function isUnread(): bool {
		return true;
	}

	public function isStarred(): bool {
		return false;
	}
}
