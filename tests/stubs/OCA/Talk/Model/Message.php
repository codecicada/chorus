<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Model;

use OCP\Comments\IComment;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Message {
	public function getComment(): ?IComment {
		return null;
	}

	public function getExpirationDateTime(): ?\DateTimeInterface {
		return null;
	}

	public function getVisibility(): bool {
		return true;
	}

	public function getMessage(): string {
		return '';
	}

	public function getMessageParameters(): array {
		return [];
	}

	public function getMessageType(): string {
		return 'comment';
	}

	public function getActorType(): string {
		return '';
	}

	public function getActorId(): string {
		return '';
	}

	public function getActorDisplayName(): string {
		return '';
	}

	public function isReplyable(): bool {
		return true;
	}
}
