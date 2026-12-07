<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Model;

use OCP\IUser;

/**
 * Stub of Talk's checked invitations (Talk 24.0.8), for the unit tests only.
 */
class InvitationList {
	/** @var array<string, IUser> */
	protected array $validUsers = [];
	/** @var list<string> */
	protected array $invalidUsers = [];

	/**
	 * @param array<string, IUser> $valid
	 * @param list<string> $invalid
	 */
	public function setUserResults(array $valid, array $invalid): void {
		$this->validUsers = $valid;
		$this->invalidUsers = $invalid;
	}

	/** @return array<string, IUser> */
	public function getUsers(): array {
		return $this->validUsers;
	}

	/** @return array<string, list<string>> */
	public function getInvalidList(): array {
		return array_filter(['users' => $this->invalidUsers]);
	}

	public function hasValidInvitations(): bool {
		return $this->validUsers !== [];
	}

	public function hasInvalidInvitations(): bool {
		return $this->invalidUsers !== [];
	}
}
