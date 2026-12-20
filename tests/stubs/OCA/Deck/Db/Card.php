<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Db;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class Card implements \JsonSerializable {
	public function getId(): int {
		return 0;
	}

	public function getTitle(): string {
		return '';
	}

	public function getStackId(): int {
		return 0;
	}

	public function getType(): string {
		return 'plain';
	}

	public function getOwner(): string {
		return '';
	}

	public function getDescription(): ?string {
		return null;
	}

	public function getOrder(): int {
		return 0;
	}

	public function getDuedate(): ?\DateTimeInterface {
		return null;
	}

	public function getStartdate(): ?\DateTimeInterface {
		return null;
	}

	public function getColor(): ?string {
		return null;
	}

	public function getDone(): ?\DateTimeInterface {
		return null;
	}

	public function getArchived(): bool {
		return false;
	}

	/** Unix seconds. */
	public function getCreatedAt(): int {
		return 0;
	}

	/** Unix seconds; Deck also sets it when it reorders a stack's cards. */
	public function getLastModified(): int {
		return 0;
	}

	public function jsonSerialize(): array {
		return [];
	}
}
